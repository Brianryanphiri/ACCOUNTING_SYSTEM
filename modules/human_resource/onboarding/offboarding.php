<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$page_title = "Offboarding - HR Workflow";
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
        /* Same base styles as onboarding.php */
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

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

        .status-badge {
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
        }

        .status-initiated {
            background: linear-gradient(135deg, #f59e0b 0%, #fbbf24 100%);
            color: white;
        }

        .status-clearance {
            background: linear-gradient(135deg, #3b82f6 0%, #60a5fa 100%);
            color: white;
        }

        .status-final-settlement {
            background: linear-gradient(135deg, #8b5cf6 0%, #a78bfa 100%);
            color: white;
        }

        .status-completed {
            background: linear-gradient(135deg, #10b981 0%, #34d399 100%);
            color: white;
        }

        .status-cancelled {
            background: linear-gradient(135deg, #6b7280 0%, #9ca3af 100%);
            color: white;
        }

        .exit-type {
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
        }

        .type-resignation {
            background: #dbeafe;
            color: #1e40af;
        }

        .type-termination {
            background: #fee2e2;
            color: #991b1b;
        }

        .type-retirement {
            background: #fef3c7;
            color: #92400e;
        }

        .type-redundancy {
            background: #e0e7ff;
            color: #3730a3;
        }
    </style>
</head>

<body class="py-8">

    <div class="floating-icons">
        <i class="floating-icon fas fa-user-minus"></i>
        <i class="floating-icon fas fa-file-export"></i>
        <i class="floating-icon fas fa-handshake"></i>
    </div>

    <div class="container mx-auto px-4 max-w-7xl">

        <!-- Header -->
        <div class="flex items-center justify-between mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-user-minus text-red-600 mr-3"></i>Offboarding Workflow
                </h1>
                <p class="text-gray-600">Manage employee exit processes and separations</p>
            </div>
            <div class="flex items-center space-x-4">
                <a href="../human_resource.php"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 flex items-center">
                    <i class="fas fa-arrow-left mr-2"></i> Back to HR
                </a>
                <button onclick="initiateExit()"
                    class="px-6 py-3 bg-gradient-to-r from-red-500 to-pink-600 text-white rounded-xl hover:opacity-90 flex items-center">
                    <i class="fas fa-plus mr-2"></i> Initiate Exit
                </button>
            </div>
        </div>

        <!-- Quick Stats -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <div class="dashboard-card p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-600">Active Exits</p>
                        <h3 class="text-3xl font-bold text-gray-800 mt-2">8</h3>
                    </div>
                    <i class="fas fa-user-clock text-3xl text-orange-500"></i>
                </div>
            </div>

            <div class="dashboard-card p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-600">This Month</p>
                        <h3 class="text-3xl font-bold text-gray-800 mt-2">5</h3>
                    </div>
                    <i class="fas fa-calendar-alt text-3xl text-blue-500"></i>
                </div>
            </div>

            <div class="dashboard-card p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-600">Pending Clearance</p>
                        <h3 class="text-3xl font-bold text-gray-800 mt-2">12</h3>
                    </div>
                    <i class="fas fa-clipboard-check text-3xl text-purple-500"></i>
                </div>
            </div>

            <div class="dashboard-card p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-600">Avg. Duration</p>
                        <h3 class="text-3xl font-bold text-gray-800 mt-2">7.5</h3>
                        <p class="text-sm text-gray-600">days</p>
                    </div>
                    <i class="fas fa-chart-line text-3xl text-green-500"></i>
                </div>
            </div>
        </div>

        <!-- Main Content -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">

            <!-- Left Column: Active Exits -->
            <div class="lg:col-span-2">
                <div class="dashboard-card p-6 mb-8">
                    <div class="flex items-center justify-between mb-6">
                        <div class="flex items-center">
                            <div
                                class="w-12 h-12 rounded-xl bg-gradient-to-br from-red-100 to-red-300 text-red-700 flex items-center justify-center mr-3">
                                <i class="fas fa-user-clock"></i>
                            </div>
                            <div>
                                <h2 class="text-xl font-bold text-gray-800">Active Exit Processes</h2>
                                <p class="text-gray-600">Employees currently in offboarding</p>
                            </div>
                        </div>
                        <div class="flex space-x-2">
                            <button onclick="filterExits('all')"
                                class="px-4 py-2 bg-red-100 text-red-700 rounded-lg">All</button>
                            <button onclick="filterExits('this-week')"
                                class="px-4 py-2 bg-orange-100 text-orange-700 rounded-lg">This Week</button>
                            <button onclick="filterExits('overdue')"
                                class="px-4 py-2 bg-pink-100 text-pink-700 rounded-lg">Overdue</button>
                        </div>
                    </div>

                    <!-- Exit List -->
                    <div class="space-y-4">
                        <!-- Exit Item 1 -->
                        <div class="border border-gray-200 rounded-xl p-5 hover:border-red-300 transition">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center">
                                    <div
                                        class="w-12 h-12 rounded-full bg-gradient-to-br from-red-500 to-pink-600 flex items-center justify-center text-white font-bold mr-4">
                                        MS
                                    </div>
                                    <div>
                                        <h4 class="font-bold text-gray-800">Michael Scott</h4>
                                        <div class="flex items-center text-sm text-gray-600 mt-1">
                                            <i class="fas fa-briefcase mr-2"></i>
                                            <span>Regional Manager</span>
                                            <i class="fas fa-building mx-2"></i>
                                            <span>Sales</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div class="flex items-center space-x-3">
                                        <span class="exit-type type-resignation">Resignation</span>
                                        <span class="status-badge status-clearance">Clearance</span>
                                    </div>
                                    <div class="text-sm text-gray-500 mt-2">
                                        <i class="fas fa-calendar mr-1"></i>
                                        Last Day: Jan 30, 2026
                                    </div>
                                </div>
                            </div>

                            <div class="mt-4 grid grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm text-gray-600">Notice Period</label>
                                    <p class="font-medium">30 days</p>
                                </div>
                                <div>
                                    <label class="block text-sm text-gray-600">Days Remaining</label>
                                    <p class="font-medium text-red-600">15 days</p>
                                </div>
                            </div>

                            <div class="mt-4 flex justify-between items-center">
                                <div class="text-sm text-gray-600">
                                    <i class="fas fa-clipboard-list mr-2"></i>
                                    <span>4/8 clearance items pending</span>
                                </div>
                                <div class="flex space-x-2">
                                    <button onclick="viewExitDetails(1)"
                                        class="px-4 py-2 bg-blue-50 text-blue-700 rounded-lg hover:bg-blue-100">
                                        View Details
                                    </button>
                                    <button onclick="manageClearance(1)"
                                        class="px-4 py-2 bg-purple-50 text-purple-700 rounded-lg hover:bg-purple-100">
                                        Clearance
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Exit Item 2 -->
                        <div class="border border-gray-200 rounded-xl p-5 hover:border-red-300 transition">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center">
                                    <div
                                        class="w-12 h-12 rounded-full bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center text-white font-bold mr-4">
                                        DW
                                    </div>
                                    <div>
                                        <h4 class="font-bold text-gray-800">David Wilson</h4>
                                        <div class="flex items-center text-sm text-gray-600 mt-1">
                                            <i class="fas fa-calculator mr-2"></i>
                                            <span>Accountant</span>
                                            <i class="fas fa-building mx-2"></i>
                                            <span>Finance</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div class="flex items-center space-x-3">
                                        <span class="exit-type type-retirement">Retirement</span>
                                        <span class="status-badge status-final-settlement">Final Settlement</span>
                                    </div>
                                    <div class="text-sm text-gray-500 mt-2">
                                        <i class="fas fa-calendar mr-1"></i>
                                        Last Day: Jan 25, 2026
                                    </div>
                                </div>
                            </div>

                            <div class="mt-4">
                                <div class="flex justify-between text-sm text-gray-600 mb-2">
                                    <span>Final Settlement Amount</span>
                                    <span class="font-bold text-green-600">MWK 2,450,000</span>
                                </div>
                                <div class="text-sm text-gray-600">
                                    <i class="fas fa-info-circle mr-2"></i>
                                    <span>Includes: Final salary + Leave encashment + Gratuity</span>
                                </div>
                            </div>

                            <div class="mt-4 flex justify-between items-center">
                                <div class="text-sm text-gray-600">
                                    <i class="fas fa-file-invoice-dollar mr-2"></i>
                                    <span>Settlement processing in progress</span>
                                </div>
                                <div class="flex space-x-2">
                                    <button onclick="viewExitDetails(2)"
                                        class="px-4 py-2 bg-blue-50 text-blue-700 rounded-lg hover:bg-blue-100">
                                        View Details
                                    </button>
                                    <button onclick="processSettlement(2)"
                                        class="px-4 py-2 bg-green-50 text-green-700 rounded-lg hover:bg-green-100">
                                        Settlement
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Exit Checklist Templates -->
                <div class="dashboard-card p-6">
                    <div class="flex items-center justify-between mb-6">
                        <div class="flex items-center">
                            <div
                                class="w-12 h-12 rounded-xl bg-gradient-to-br from-purple-100 to-purple-300 text-purple-700 flex items-center justify-center mr-3">
                                <i class="fas fa-clipboard-check"></i>
                            </div>
                            <div>
                                <h2 class="text-xl font-bold text-gray-800">Exit Checklist Templates</h2>
                                <p class="text-gray-600">Standard clearance checklists</p>
                            </div>
                        </div>
                        <button onclick="createChecklistTemplate()"
                            class="px-4 py-2 bg-purple-50 text-purple-700 rounded-lg hover:bg-purple-100">
                            Create Template
                        </button>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="p-4 border border-purple-100 rounded-xl">
                            <h4 class="font-semibold text-gray-800 mb-2">Standard Exit</h4>
                            <p class="text-sm text-gray-600 mb-3">General employee separation</p>
                            <div class="flex items-center text-sm text-gray-500">
                                <i class="fas fa-list-check mr-2"></i>
                                <span>12 clearance items</span>
                            </div>
                        </div>

                        <div class="p-4 border border-red-100 rounded-xl">
                            <h4 class="font-semibold text-gray-800 mb-2">Managerial Level</h4>
                            <p class="text-sm text-gray-600 mb-3">Executive separation process</p>
                            <div class="flex items-center text-sm text-gray-500">
                                <i class="fas fa-list-check mr-2"></i>
                                <span>18 clearance items</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column: Quick Actions -->
            <div class="space-y-8">
                <!-- Quick Actions -->
                <div class="dashboard-card p-6">
                    <div class="flex items-center mb-6">
                        <div
                            class="w-12 h-12 rounded-xl bg-gradient-to-br from-orange-100 to-orange-300 text-orange-700 flex items-center justify-center mr-3">
                            <i class="fas fa-bolt"></i>
                        </div>
                        <div>
                            <h2 class="text-xl font-bold text-gray-800">Quick Actions</h2>
                            <p class="text-gray-600">Common offboarding tasks</p>
                        </div>
                    </div>

                    <div class="space-y-3">
                        <button onclick="conductExitInterview()"
                            class="w-full flex items-center justify-between p-4 bg-blue-50 hover:bg-blue-100 rounded-xl transition">
                            <div class="flex items-center">
                                <i class="fas fa-comments text-blue-600 mr-3"></i>
                                <div>
                                    <h4 class="font-semibold text-gray-800">Exit Interview</h4>
                                    <p class="text-sm text-gray-600">Schedule and conduct</p>
                                </div>
                            </div>
                            <i class="fas fa-chevron-right text-blue-400"></i>
                        </button>

                        <button onclick="assetRecovery()"
                            class="w-full flex items-center justify-between p-4 bg-green-50 hover:bg-green-100 rounded-xl transition">
                            <div class="flex items-center">
                                <i class="fas fa-laptop text-green-600 mr-3"></i>
                                <div>
                                    <h4 class="font-semibold text-gray-800">Asset Recovery</h4>
                                    <p class="text-sm text-gray-600">Company property return</p>
                                </div>
                            </div>
                            <i class="fas fa-chevron-right text-green-400"></i>
                        </button>

                        <button onclick="accessRevocation()"
                            class="w-full flex items-center justify-between p-4 bg-red-50 hover:bg-red-100 rounded-xl transition">
                            <div class="flex items-center">
                                <i class="fas fa-user-lock text-red-600 mr-3"></i>
                                <div>
                                    <h4 class="font-semibold text-gray-800">Access Revocation</h4>
                                    <p class="text-sm text-gray-600">System access removal</p>
                                </div>
                            </div>
                            <i class="fas fa-chevron-right text-red-400"></i>
                        </button>

                        <button onclick="finalSettlement()"
                            class="w-full flex items-center justify-between p-4 bg-purple-50 hover:bg-purple-100 rounded-xl transition">
                            <div class="flex items-center">
                                <i class="fas fa-money-check-alt text-purple-600 mr-3"></i>
                                <div>
                                    <h4 class="font-semibold text-gray-800">Final Settlement</h4>
                                    <p class="text-sm text-gray-600">Calculate and process</p>
                                </div>
                            </div>
                            <i class="fas fa-chevron-right text-purple-400"></i>
                        </button>
                    </div>
                </div>

                <!-- Recent Exits -->
                <div class="dashboard-card p-6">
                    <div class="flex items-center justify-between mb-6">
                        <h2 class="text-xl font-bold text-gray-800">Recently Completed</h2>
                        <button onclick="viewAllExits()" class="text-sm text-gray-600 hover:text-gray-800">
                            View All
                        </button>
                    </div>

                    <div class="space-y-4">
                        <div class="flex items-center">
                            <div class="w-10 h-10 rounded-full bg-gray-200 flex items-center justify-center mr-3">
                                <i class="fas fa-user text-gray-600"></i>
                            </div>
                            <div class="flex-1">
                                <h4 class="font-medium text-gray-800">Jennifer Lee</h4>
                                <p class="text-sm text-gray-600">Completed: Jan 10, 2026</p>
                            </div>
                            <span class="exit-type type-resignation text-xs">Resigned</span>
                        </div>

                        <div class="flex items-center">
                            <div class="w-10 h-10 rounded-full bg-gray-200 flex items-center justify-center mr-3">
                                <i class="fas fa-user text-gray-600"></i>
                            </div>
                            <div class="flex-1">
                                <h4 class="font-medium text-gray-800">Robert Chen</h4>
                                <p class="text-sm text-gray-600">Completed: Jan 8, 2026</p>
                            </div>
                            <span class="exit-type type-retirement text-xs">Retired</span>
                        </div>
                    </div>
                </div>

                <!-- Statistics -->
                <div class="dashboard-card p-6">
                    <h2 class="text-xl font-bold text-gray-800 mb-4">Exit Statistics</h2>
                    <div class="space-y-4">
                        <div>
                            <div class="flex justify-between text-sm text-gray-600 mb-1">
                                <span>Resignation</span>
                                <span>60%</span>
                            </div>
                            <div class="h-2 bg-gray-200 rounded-full">
                                <div class="h-full bg-blue-500 rounded-full" style="width: 60%"></div>
                            </div>
                        </div>

                        <div>
                            <div class="flex justify-between text-sm text-gray-600 mb-1">
                                <span>Retirement</span>
                                <span>25%</span>
                            </div>
                            <div class="h-2 bg-gray-200 rounded-full">
                                <div class="h-full bg-green-500 rounded-full" style="width: 25%"></div>
                            </div>
                        </div>

                        <div>
                            <div class="flex justify-between text-sm text-gray-600 mb-1">
                                <span>Termination</span>
                                <span>10%</span>
                            </div>
                            <div class="h-2 bg-gray-200 rounded-full">
                                <div class="h-full bg-red-500 rounded-full" style="width: 10%"></div>
                            </div>
                        </div>

                        <div>
                            <div class="flex justify-between text-sm text-gray-600 mb-1">
                                <span>Other</span>
                                <span>5%</span>
                            </div>
                            <div class="h-2 bg-gray-200 rounded-full">
                                <div class="h-full bg-gray-500 rounded-full" style="width: 5%"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Initiate Exit Modal -->
    <div id="initiateExitModal"
        class="fixed inset-0 bg-black bg-opacity-50 hidden items-center justify-center z-50 p-4">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl">
            <div class="p-6 border-b">
                <h3 class="text-xl font-bold text-gray-800">Initiate Exit Process</h3>
            </div>

            <div class="p-6">
                <form id="exitForm">
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Select Employee</label>
                            <select class="w-full border-2 border-gray-300 rounded-xl p-3 focus:border-red-500"
                                required>
                                <option value="">Choose employee...</option>
                                <option value="1">Michael Scott - Regional Manager</option>
                                <option value="2">David Wilson - Accountant</option>
                            </select>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Exit Type</label>
                                <select class="w-full border-2 border-gray-300 rounded-xl p-3 focus:border-red-500"
                                    required>
                                    <option value="resignation">Resignation</option>
                                    <option value="retirement">Retirement</option>
                                    <option value="termination">Termination</option>
                                    <option value="redundancy">Redundancy</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Last Working Day</label>
                                <input type="date"
                                    class="w-full border-2 border-gray-300 rounded-xl p-3 focus:border-red-500"
                                    required>
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Reason for Exit</label>
                            <textarea rows="3"
                                class="w-full border-2 border-gray-300 rounded-xl p-3 focus:border-red-500"
                                placeholder="Enter reason for separation..."></textarea>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Notice Period</label>
                            <select class="w-full border-2 border-gray-300 rounded-xl p-3 focus:border-red-500">
                                <option value="7">7 days</option>
                                <option value="14">14 days</option>
                                <option value="30" selected>30 days</option>
                                <option value="60">60 days</option>
                                <option value="90">90 days</option>
                            </select>
                        </div>
                    </div>
                </form>
            </div>

            <div class="p-6 border-t flex justify-end space-x-3">
                <button onclick="closeModal('initiateExitModal')"
                    class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50">
                    Cancel
                </button>
                <button onclick="submitExit()"
                    class="px-6 py-3 bg-gradient-to-r from-red-500 to-pink-600 text-white rounded-xl hover:opacity-90">
                    Initiate Exit
                </button>
            </div>
        </div>
    </div>

    <script>
        // Modal functions
        function initiateExit() {
            document.getElementById('initiateExitModal').classList.remove('hidden');
            document.getElementById('initiateExitModal').classList.add('flex');
            // Set default date to 30 days from now
            const futureDate = new Date();
            futureDate.setDate(futureDate.getDate() + 30);
            document.querySelector('#initiateExitModal input[type="date"]').value = futureDate.toISOString().split('T')[0];
        }

        function closeModal(modalId) {
            document.getElementById(modalId).classList.add('hidden');
            document.getElementById(modalId).classList.remove('flex');
        }

        function submitExit() {
            const form = document.getElementById('exitForm');
            if (form.checkValidity()) {
                alert('Exit process initiated successfully!');
                closeModal('initiateExitModal');
                form.reset();
            } else {
                form.reportValidity();
            }
        }

        // Action functions
        function viewExitDetails(id) {
            window.location.href = `offboarding_details.php?id=${id}`;
        }

        function manageClearance(id) {
            window.location.href = `offboarding_clearance.php?id=${id}`;
        }

        function processSettlement(id) {
            window.location.href = `offboarding_settlement.php?id=${id}`;
        }

        function createChecklistTemplate() {
            alert('Opening checklist template creator...');
        }

        function conductExitInterview() {
            alert('Opening exit interview scheduler...');
        }

        function assetRecovery() {
            alert('Opening asset recovery form...');
        }

        function accessRevocation() {
            alert('Opening access revocation form...');
        }

        function finalSettlement() {
            alert('Opening final settlement calculator...');
        }

        function viewAllExits() {
            window.location.href = 'offboarding_history.php';
        }

        // Filter functions
        function filterExits(filter) {
            // Filter logic here
            alert(`Filtering by: ${filter}`);
        }
    </script>

</body>

</html>