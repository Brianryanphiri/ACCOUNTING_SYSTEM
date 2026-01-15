<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$page_title = "Payroll History & Reports - AccuFlow";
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

    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f4ff 0%, #e8edff 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        .dashboard-card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            transition: all 0.3s ease;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        .report-card {
            border-left: 5px solid;
            padding: 25px;
            height: 100%;
        }

        .report-card.blue {
            border-left-color: #0ea5e9;
        }

        .report-card.green {
            border-left-color: #22c55e;
        }

        .report-card.purple {
            border-left-color: #8b5cf6;
        }

        .report-card.orange {
            border-left-color: #f59e0b;
        }

        .chart-container {
            position: relative;
            height: 300px;
            width: 100%;
        }

        .filter-tabs {
            display: flex;
            border-bottom: 2px solid #e5e7eb;
            margin-bottom: 20px;
        }

        .filter-tab {
            padding: 12px 24px;
            cursor: pointer;
            font-weight: 500;
            border-bottom: 3px solid transparent;
            transition: all 0.3s ease;
        }

        .filter-tab.active {
            border-bottom-color: #0ea5e9;
            color: #0ea5e9;
            background: #eff6ff;
        }

        .filter-tab:hover:not(.active) {
            background: #f9fafb;
        }

        .stat-trend {
            display: inline-flex;
            align-items: center;
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
        }

        .trend-up {
            background: #d1fae5;
            color: #065f46;
        }

        .trend-down {
            background: #fee2e2;
            color: #991b1b;
        }

        .trend-neutral {
            background: #f3f4f6;
            color: #6b7280;
        }

        .report-download-btn {
            transition: all 0.3s ease;
            padding: 10px 20px;
            border-radius: 10px;
            font-weight: 500;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .report-download-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
        }
    </style>
</head>

<body class="py-8">

    <div class="container mx-auto px-4 max-w-7xl">
        <!-- Header -->
        <div class="flex items-center justify-between mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800 mb-2">
                    <i class="fas fa-chart-bar text-blue-600 mr-3"></i>Payroll History & Reports
                </h1>
                <p class="text-gray-600">View historical payroll data and generate detailed reports</p>
            </div>
            <div class="flex items-center space-x-4">
                <a href="payroll.php"
                    class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg">
                    <i class="fas fa-arrow-left mr-2"></i> Back to Payroll
                </a>
            </div>
        </div>

        <!-- Filter Tabs -->
        <div class="dashboard-card p-6 mb-8">
            <div class="filter-tabs">
                <div class="filter-tab active" onclick="switchTab('overview')">Overview</div>
                <div class="filter-tab" onclick="switchTab('monthly')">Monthly Reports</div>
                <div class="filter-tab" onclick="switchTab('employee')">Employee Reports</div>
                <div class="filter-tab" onclick="switchTab('tax')">Tax Reports</div>
                <div class="filter-tab" onclick="switchTab('custom')">Custom Reports</div>
            </div>

            <!-- Filter Controls -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Date Range</label>
                    <select class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                        <option>Last 12 Months</option>
                        <option>Year 2026</option>
                        <option>Year 2025</option>
                        <option>Custom Range</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Department</label>
                    <select class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                        <option>All Departments</option>
                        <option>Finance</option>
                        <option>HR</option>
                        <option>IT</option>
                        <option>Sales</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Report Type</label>
                    <select class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                        <option>Summary Report</option>
                        <option>Detailed Report</option>
                        <option>Comparative Report</option>
                        <option>Audit Report</option>
                    </select>
                </div>

                <div class="flex items-end">
                    <button onclick="generateReport()"
                        class="w-full py-2.5 bg-gradient-to-r from-blue-500 to-indigo-600 text-white rounded-lg hover:opacity-90 transition-all duration-300">
                        <i class="fas fa-play mr-2"></i> Generate Report
                    </button>
                </div>
            </div>
        </div>

        <!-- Overview Tab Content -->
        <div id="overviewTab" class="tab-content active">
            <!-- Key Metrics -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                <div class="dashboard-card report-card blue">
                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <p class="text-sm text-gray-500">Total Payroll YTD</p>
                            <p class="text-2xl font-bold text-gray-800">MK 221,400,000</p>
                        </div>
                        <div class="w-12 h-12 rounded-full bg-blue-100 flex items-center justify-center">
                            <i class="fas fa-money-bill-wave text-blue-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="flex items-center">
                        <span class="stat-trend trend-up mr-2">
                            <i class="fas fa-arrow-up mr-1"></i> 15.2%
                        </span>
                        <span class="text-sm text-gray-600">vs last year</span>
                    </div>
                </div>

                <div class="dashboard-card report-card green">
                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <p class="text-sm text-gray-500">Avg. Monthly Payroll</p>
                            <p class="text-2xl font-bold text-gray-800">MK 18,450,000</p>
                        </div>
                        <div class="w-12 h-12 rounded-full bg-green-100 flex items-center justify-center">
                            <i class="fas fa-chart-line text-green-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="flex items-center">
                        <span class="stat-trend trend-up mr-2">
                            <i class="fas fa-arrow-up mr-1"></i> 8.5%
                        </span>
                        <span class="text-sm text-gray-600">vs last month</span>
                    </div>
                </div>

                <div class="dashboard-card report-card purple">
                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <p class="text-sm text-gray-500">Total Taxes Paid</p>
                            <p class="text-2xl font-bold text-gray-800">MK 66,420,000</p>
                        </div>
                        <div class="w-12 h-12 rounded-full bg-purple-100 flex items-center justify-center">
                            <i class="fas fa-percentage text-purple-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="flex items-center">
                        <span class="stat-trend trend-neutral mr-2">
                            <i class="fas fa-minus mr-1"></i> 0.0%
                        </span>
                        <span class="text-sm text-gray-600">same as last year</span>
                    </div>
                </div>

                <div class="dashboard-card report-card orange">
                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <p class="text-sm text-gray-500">Active Employees</p>
                            <p class="text-2xl font-bold text-gray-800">156</p>
                        </div>
                        <div class="w-12 h-12 rounded-full bg-orange-100 flex items-center justify-center">
                            <i class="fas fa-users text-orange-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="flex items-center">
                        <span class="stat-trend trend-up mr-2">
                            <i class="fas fa-arrow-up mr-1"></i> 4.0%
                        </span>
                        <span class="text-sm text-gray-600">5 new hires</span>
                    </div>
                </div>
            </div>

            <!-- Charts -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
                <!-- Payroll Trend Chart -->
                <div class="dashboard-card p-6">
                    <div class="flex justify-between items-center mb-6">
                        <h3 class="text-lg font-bold text-gray-800">Payroll Trend (Last 12 Months)</h3>
                        <select class="text-sm border border-gray-300 rounded-lg px-3 py-1">
                            <option>Gross Pay</option>
                            <option>Net Pay</option>
                            <option>Taxes</option>
                        </select>
                    </div>
                    <div class="chart-container">
                        <canvas id="payrollTrendChart"></canvas>
                    </div>
                </div>

                <!-- Department Distribution -->
                <div class="dashboard-card p-6">
                    <div class="flex justify-between items-center mb-6">
                        <h3 class="text-lg font-bold text-gray-800">Payroll by Department</h3>
                        <button onclick="downloadChart('department')" class="text-blue-600 hover:text-blue-800">
                            <i class="fas fa-download mr-1"></i> Export
                        </button>
                    </div>
                    <div class="chart-container">
                        <canvas id="departmentChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Recent Payroll Runs -->
            <div class="dashboard-card p-6 mb-8">
                <div class="flex justify-between items-center mb-6">
                    <h3 class="text-lg font-bold text-gray-800">Recent Payroll Runs</h3>
                    <button onclick="exportPayrollHistory()"
                        class="px-4 py-2 bg-green-500 text-white rounded-lg hover:bg-green-600 transition-all duration-300">
                        <i class="fas fa-file-export mr-2"></i> Export History
                    </button>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead>
                            <tr class="border-b border-gray-200">
                                <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Period</th>
                                <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Employees</th>
                                <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Gross Pay</th>
                                <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Taxes</th>
                                <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Net Pay</th>
                                <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Status</th>
                                <th class="text-left py-3 px-4 text-sm font-semibold text-gray-600">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php for ($i = 1; $i <= 6; $i++): ?>
                                <tr class="border-b border-gray-100 hover:bg-gray-50">
                                    <td class="py-4 px-4">
                                        <div class="font-medium text-gray-800">
                                            <?= date('F Y', strtotime("-$i months")) ?>
                                        </div>
                                        <div class="text-xs text-gray-500">
                                            <?= date('Y-m', strtotime("-$i months")) ?>
                                        </div>
                                    </td>
                                    <td class="py-4 px-4">
                                        <div class="font-medium text-gray-800">
                                            <?= 156 - $i ?>
                                        </div>
                                    </td>
                                    <td class="py-4 px-4">
                                        <div class="font-bold text-green-600">MK
                                            <?= number_format(18450000 - ($i * 500000), 2) ?>
                                        </div>
                                    </td>
                                    <td class="py-4 px-4">
                                        <div class="font-medium text-red-600">MK
                                            <?= number_format(6400000 - ($i * 200000), 2) ?>
                                        </div>
                                    </td>
                                    <td class="py-4 px-4">
                                        <div class="font-bold text-blue-600">MK
                                            <?= number_format(12050000 - ($i * 300000), 2) ?>
                                        </div>
                                    </td>
                                    <td class="py-4 px-4">
                                        <span
                                            class="px-3 py-1 rounded-full text-xs font-semibold <?= $i === 1 ? 'bg-green-100 text-green-800' : 'bg-blue-100 text-blue-800' ?>">
                                            <?= $i === 1 ? 'Completed' : 'Archived' ?>
                                        </span>
                                    </td>
                                    <td class="py-4 px-4">
                                        <div class="flex space-x-2">
                                            <button onclick="viewPayrollDetails('<?= date('Y-m', strtotime("-$i months")) ?>')"
                                                class="text-blue-600 hover:text-blue-800" title="View">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <button onclick="downloadPayrollReport('<?= date('Y-m', strtotime("-$i months")) ?>')"
                                                class="text-green-600 hover:text-green-800" title="Download">
                                                <i class="fas fa-download"></i>
                                            </button>
                                            <button onclick="reconcilePayroll('<?= date('Y-m', strtotime("-$i months")) ?>')"
                                                class="text-purple-600 hover:text-purple-800" title="Reconcile">
                                                <i class="fas fa-balance-scale"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endfor; ?>
                        </tbody>
                    </table>
                </div>

                <div class="flex justify-center mt-6">
                    <button onclick="loadMoreHistory()"
                        class="px-4 py-2 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300">
                        <i class="fas fa-history mr-2"></i> Load More History
                    </button>
                </div>
            </div>

            <!-- Quick Reports -->
            <div class="dashboard-card p-6">
                <h3 class="text-lg font-bold text-gray-800 mb-6">Quick Reports</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                    <button onclick="generateYTDReport()"
                        class="report-download-btn bg-gradient-to-r from-green-500 to-emerald-600 text-white">
                        <i class="fas fa-calendar-alt mr-2"></i> YTD Report
                    </button>

                    <button onclick="generateTaxReport()"
                        class="report-download-btn bg-gradient-to-r from-blue-500 to-indigo-600 text-white">
                        <i class="fas fa-percentage mr-2"></i> Tax Report
                    </button>

                    <button onclick="generateEmployeeReport()"
                        class="report-download-btn bg-gradient-to-r from-purple-500 to-pink-600 text-white">
                        <i class="fas fa-users mr-2"></i> Employee Report
                    </button>

                    <button onclick="generateBankReport()"
                        class="report-download-btn bg-gradient-to-r from-orange-500 to-red-600 text-white">
                        <i class="fas fa-university mr-2"></i> Bank Report
                    </button>
                </div>
            </div>
        </div>

        <!-- Monthly Reports Tab (Initially hidden) -->
        <div id="monthlyTab" class="tab-content hidden">
            <!-- Monthly report content would go here -->
            <div class="dashboard-card p-6">
                <h3 class="text-lg font-bold text-gray-800 mb-4">Monthly Reports</h3>
                <p class="text-gray-600">Select a month to view detailed report...</p>
            </div>
        </div>
    </div>

    <script>
        // Chart instances
        let payrollTrendChart, departmentChart;

        // Switch between tabs
        function switchTab(tabName) {
            // Update active tab
            document.querySelectorAll('.filter-tab').forEach(tab => {
                tab.classList.remove('active');
            });
            event.target.classList.add('active');

            // Show active content
            document.querySelectorAll('.tab-content').forEach(content => {
                content.classList.remove('active');
                content.classList.add('hidden');
            });
            document.getElementById(tabName + 'Tab').classList.remove('hidden');
            document.getElementById(tabName + 'Tab').classList.add('active');
        }

        // Initialize charts
        function initCharts() {
            // Payroll Trend Chart
            const trendCtx = document.getElementById('payrollTrendChart').getContext('2d');
            payrollTrendChart = new Chart(trendCtx, {
                type: 'line',
                data: {
                    labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
                    datasets: [{
                        label: 'Gross Pay (MWK)',
                        data: [16.5, 17.2, 17.8, 18.1, 18.3, 18.0, 18.5, 18.8, 19.2, 19.5, 20.1, 20.5],
                        borderColor: '#22c55e',
                        backgroundColor: 'rgba(34, 197, 94, 0.1)',
                        borderWidth: 3,
                        fill: true,
                        tension: 0.4
                    }, {
                        label: 'Net Pay (MWK)',
                        data: [12.1, 12.5, 12.9, 13.2, 13.4, 13.1, 13.5, 13.8, 14.1, 14.3, 14.8, 15.1],
                        borderColor: '#0ea5e9',
                        backgroundColor: 'rgba(14, 165, 233, 0.1)',
                        borderWidth: 3,
                        fill: true,
                        tension: 0.4
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: false,
                            title: {
                                display: true,
                                text: 'Amount (Millions MWK)'
                            },
                            ticks: {
                                callback: function (value) {
                                    return 'MK ' + value + 'M';
                                }
                            }
                        }
                    },
                    plugins: {
                        tooltip: {
                            callbacks: {
                                label: function (context) {
                                    return context.dataset.label + ': MK ' + context.parsed.y + 'M';
                                }
                            }
                        }
                    }
                }
            });

            // Department Distribution Chart
            const deptCtx = document.getElementById('departmentChart').getContext('2d');
            departmentChart = new Chart(deptCtx, {
                type: 'doughnut',
                data: {
                    labels: ['Finance', 'HR', 'IT', 'Sales', 'Marketing', 'Operations', 'Production'],
                    datasets: [{
                        data: [25, 15, 20, 18, 10, 7, 5],
                        backgroundColor: [
                            '#22c55e', '#0ea5e9', '#8b5cf6', '#f59e0b',
                            '#ec4899', '#14b8a6', '#f97316'
                        ],
                        borderWidth: 2,
                        borderColor: '#ffffff'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'right',
                        },
                        tooltip: {
                            callbacks: {
                                label: function (context) {
                                    const value = context.parsed;
                                    const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                    const percentage = Math.round((value / total) * 100);
                                    return `${context.label}: ${percentage}% (MK ${value}M)`;
                                }
                            }
                        }
                    }
                }
            });
        }

        // Generate report
        function generateReport() {
            const dateRange = document.querySelector('select').value;
            alert(`Generating report for: ${dateRange}`);
            // In real implementation, generate and display report
        }

        // Download chart as image
        function downloadChart(chartType) {
            alert(`Downloading ${chartType} chart as image...`);
            // In real implementation, download chart image
        }

        // Export payroll history
        function exportPayrollHistory() {
            alert('Exporting payroll history to Excel...');
            // In real implementation, export history data
        }

        // View payroll details
        function viewPayrollDetails(period) {
            alert(`Viewing details for period: ${period}`);
            // In real implementation, show detailed view
        }

        // Download payroll report
        function downloadPayrollReport(period) {
            alert(`Downloading report for period: ${period}`);
            // In real implementation, generate and download report
        }

        // Reconcile payroll
        function reconcilePayroll(period) {
            alert(`Starting reconciliation for period: ${period}`);
            // In real implementation, start reconciliation process
        }

        // Load more history
        function loadMoreHistory() {
            alert('Loading more history...');
            // In real implementation, load more records
        }

        // Quick report generators
        function generateYTDReport() {
            alert('Generating Year-to-Date report...');
            // In real implementation, generate YTD report
        }

        function generateTaxReport() {
            alert('Generating Tax report...');
            // In real implementation, generate tax report
        }

        function generateEmployeeReport() {
            alert('Generating Employee report...');
            // In real implementation, generate employee report
        }

        function generateBankReport() {
            alert('Generating Bank report...');
            // In real implementation, generate bank report
        }

        // Initialize
        document.addEventListener('DOMContentLoaded', function () {
            initCharts();
        });
    </script>

</body>

</html>