<?php
// Start session
session_start();

// Define BASE_URL if not already defined
if (!defined('BASE_URL')) {
    // Automatically detect base URL
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
    $host = $_SERVER['HTTP_HOST'];
    $script_name = $_SERVER['SCRIPT_NAME'];
    $dir_name = dirname($script_name);

    // Go up one level from /includes/ to root
    $base_path = dirname($dir_name);

    // Ensure it ends with a slash
    $base_url = $protocol . $host . $base_path . '/';
    define('BASE_URL', $base_url);
}

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: " . BASE_URL . "auth/login.php");
    exit;
}

// Include database connection with absolute path
require_once __DIR__ . '/db_connect.php';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Initializing Mwambo Accounting System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800;900&family=Roboto+Mono:wght@300;400;500&display=swap');

        :root {
            --primary-blue: #2563eb;
            --secondary-blue: #3b82f6;
            --accent-green: #10b981;
            --accent-red: #ef4444;
            --accent-purple: #8b5cf6;
            --dark-bg: #0f172a;
            --darker-bg: #020617;
            --card-bg: #1e293b;
            --text-primary: #f8fafc;
            --text-secondary: #94a3b8;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: var(--darker-bg);
            color: var(--text-primary);
            min-height: 100vh;
            overflow: hidden;
            position: relative;
        }

        .container {
            width: 100%;
            max-width: 1400px;
            margin: 0 auto;
            padding: 2rem;
            position: relative;
            z-index: 10;
        }

        /* Background Animation */
        .bg-animation {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: 1;
            overflow: hidden;
        }

        .floating-element {
            position: absolute;
            opacity: 0.1;
            animation: float 20s infinite linear;
        }

        .floating-element:nth-child(1) {
            top: 10%;
            left: 5%;
            animation-delay: 0s;
        }

        .floating-element:nth-child(2) {
            top: 20%;
            right: 10%;
            animation-delay: -5s;
        }

        .floating-element:nth-child(3) {
            bottom: 30%;
            left: 15%;
            animation-delay: -10s;
        }

        .floating-element:nth-child(4) {
            bottom: 20%;
            right: 20%;
            animation-delay: -15s;
        }

        /* Main Loading Structure */
        .loading-wrapper {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 3rem;
            min-height: 90vh;
            align-items: center;
        }

        /* Left Panel - System Info */
        .system-info {
            display: flex;
            flex-direction: column;
            gap: 2.5rem;
        }

        .logo-container {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .logo-icon {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, var(--primary-blue), var(--accent-purple));
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.5rem;
            animation: logoPulse 3s infinite ease-in-out;
            box-shadow: 0 10px 30px rgba(37, 99, 235, 0.3);
        }

        .logo-text {
            font-size: 3.5rem;
            font-weight: 800;
            background: linear-gradient(90deg, var(--primary-blue), var(--accent-purple));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            letter-spacing: -0.5px;
        }

        .system-tagline {
            font-size: 1.4rem;
            color: var(--text-secondary);
            margin-bottom: 2rem;
            line-height: 1.6;
        }

        /* Loading Progress Main */
        .loading-main {
            background: rgba(30, 41, 59, 0.7);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 2.5rem;
            border: 1px solid rgba(255, 255, 255, 0.1);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
        }

        .loading-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
        }

        .loading-title {
            font-size: 1.8rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .loading-percentage {
            font-size: 3rem;
            font-weight: 800;
            background: linear-gradient(90deg, var(--accent-green), var(--secondary-blue));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            font-family: 'Roboto Mono', monospace;
        }

        .progress-container {
            height: 12px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 6px;
            overflow: hidden;
            margin-bottom: 2.5rem;
            position: relative;
        }

        .progress-bar {
            height: 100%;
            width: 0%;
            background: linear-gradient(90deg, var(--primary-blue), var(--accent-green));
            border-radius: 6px;
            transition: width 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .progress-bar::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            animation: progressShine 2s infinite;
        }

        /* Loading Stages */
        .loading-stages {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1.5rem;
            margin-bottom: 2.5rem;
        }

        .stage {
            background: rgba(255, 255, 255, 0.05);
            border-radius: 12px;
            padding: 1.5rem;
            display: flex;
            align-items: center;
            gap: 1rem;
            transition: all 0.3s ease;
            border: 1px solid transparent;
        }

        .stage.active {
            background: rgba(37, 99, 235, 0.15);
            border-color: var(--primary-blue);
            transform: translateY(-2px);
        }

        .stage.completed {
            background: rgba(16, 185, 129, 0.15);
            border-color: var(--accent-green);
        }

        .stage-icon {
            width: 50px;
            height: 50px;
            background: var(--card-bg);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            flex-shrink: 0;
        }

        .stage.active .stage-icon {
            background: linear-gradient(135deg, var(--primary-blue), var(--accent-purple));
        }

        .stage.completed .stage-icon {
            background: linear-gradient(135deg, var(--accent-green), #34d399);
        }

        .stage-info h4 {
            font-size: 1.1rem;
            font-weight: 600;
            margin-bottom: 0.25rem;
        }

        .stage-info p {
            font-size: 0.9rem;
            color: var(--text-secondary);
        }

        /* Status Console */
        .status-console {
            background: rgba(0, 0, 0, 0.3);
            border-radius: 12px;
            padding: 1.5rem;
            height: 200px;
            overflow-y: auto;
            margin-bottom: 2rem;
            border: 1px solid rgba(255, 255, 255, 0.1);
        }

        .console-header {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 1rem;
            padding-bottom: 0.75rem;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }

        .console-header i {
            color: var(--accent-green);
        }

        .console-messages {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
        }

        .console-message {
            display: flex;
            align-items: flex-start;
            gap: 0.75rem;
            font-size: 0.9rem;
            font-family: 'Roboto Mono', monospace;
            animation: messageIn 0.3s ease;
        }

        .message-time {
            color: var(--accent-green);
            font-weight: 500;
            min-width: 70px;
        }

        .message-content {
            color: var(--text-secondary);
        }

        .message-success {
            color: var(--accent-green);
        }

        .message-warning {
            color: #f59e0b;
        }

        .message-error {
            color: var(--accent-red);
        }

        .message-info {
            color: var(--secondary-blue);
        }

        /* Right Panel - Financial Visualization */
        .visualization-panel {
            display: flex;
            flex-direction: column;
            gap: 2.5rem;
        }

        .finance-stats {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1.5rem;
        }

        .stat-card {
            background: linear-gradient(135deg, var(--card-bg), #2d3748);
            border-radius: 16px;
            padding: 1.5rem;
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
            border: 1px solid rgba(255, 255, 255, 0.1);
            transition: transform 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
        }

        .stat-header {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }

        .stat-1 .stat-icon {
            background: rgba(37, 99, 235, 0.2);
            color: var(--primary-blue);
        }

        .stat-2 .stat-icon {
            background: rgba(16, 185, 129, 0.2);
            color: var(--accent-green);
        }

        .stat-3 .stat-icon {
            background: rgba(139, 92, 246, 0.2);
            color: var(--accent-purple);
        }

        .stat-4 .stat-icon {
            background: rgba(245, 158, 11, 0.2);
            color: #f59e0b;
        }

        .stat-value {
            font-size: 2.2rem;
            font-weight: 800;
            font-family: 'Roboto Mono', monospace;
        }

        .stat-label {
            font-size: 0.9rem;
            color: var(--text-secondary);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* Charts Container - FIXED HEIGHT */
        .charts-container {
            display: grid;
            grid-template-columns: 1fr;
            gap: 1.5rem;
        }

        .chart-card {
            background: var(--card-bg);
            border-radius: 16px;
            padding: 1.5rem;
            border: 1px solid rgba(255, 255, 255, 0.1);
            height: 280px;
            /* FIXED HEIGHT */
            overflow: hidden;
            /* PREVENT OVERFLOW */
        }

        .chart-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }

        .chart-title {
            font-size: 1.2rem;
            font-weight: 600;
        }

        /* FIXED CANVAS CONTAINER */
        .chart-canvas-container {
            height: 180px;
            /* FIXED HEIGHT FOR CANVAS */
            width: 100%;
            position: relative;
        }

        .chart-canvas-container canvas {
            position: absolute;
            top: 0;
            left: 0;
            width: 100% !important;
            height: 100% !important;
        }

        /* Particle System */
        .particle-system {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            pointer-events: none;
            z-index: 5;
        }

        .particle {
            position: absolute;
            width: 4px;
            height: 4px;
            background: var(--primary-blue);
            border-radius: 50%;
            opacity: 0.5;
        }

        /* Financial Flow Animation */
        .financial-flow {
            position: absolute;
            width: 100%;
            height: 100%;
            top: 0;
            left: 0;
            pointer-events: none;
            z-index: 2;
        }

        .flow-line {
            position: absolute;
            height: 2px;
            background: linear-gradient(90deg, transparent, var(--accent-green), transparent);
            animation: flowMove 3s linear infinite;
            opacity: 0.3;
        }

        /* System Details */
        .system-details {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 3rem;
            padding-top: 2rem;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
        }

        .detail-item {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 0.5rem;
        }

        .detail-value {
            font-size: 1.8rem;
            font-weight: 700;
            font-family: 'Roboto Mono', monospace;
        }

        .detail-label {
            font-size: 0.9rem;
            color: var(--text-secondary);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* Skip Button */
        .skip-button {
            position: fixed;
            bottom: 2rem;
            right: 2rem;
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            color: var(--text-primary);
            padding: 1rem 2rem;
            border-radius: 50px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            z-index: 100;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            backdrop-filter: blur(10px);
        }

        .skip-button:hover {
            background: rgba(255, 255, 255, 0.2);
            transform: translateY(-2px);
        }

        /* Animations */
        @keyframes float {

            0%,
            100% {
                transform: translate(0, 0) rotate(0deg);
            }

            25% {
                transform: translate(20px, -20px) rotate(5deg);
            }

            50% {
                transform: translate(0, -40px) rotate(0deg);
            }

            75% {
                transform: translate(-20px, -20px) rotate(-5deg);
            }
        }

        @keyframes logoPulse {

            0%,
            100% {
                transform: scale(1);
                box-shadow: 0 10px 30px rgba(37, 99, 235, 0.3);
            }

            50% {
                transform: scale(1.05);
                box-shadow: 0 15px 40px rgba(37, 99, 235, 0.5);
            }
        }

        @keyframes progressShine {
            0% {
                transform: translateX(-100%);
            }

            100% {
                transform: translateX(100%);
            }
        }

        @keyframes messageIn {
            from {
                opacity: 0;
                transform: translateY(10px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes flowMove {
            0% {
                transform: translateX(-100%);
            }

            100% {
                transform: translateX(200%);
            }
        }

        @keyframes particleFloat {
            0% {
                transform: translateY(0) rotate(0deg);
                opacity: 0;
            }

            10% {
                opacity: 1;
            }

            90% {
                opacity: 1;
            }

            100% {
                transform: translateY(-100px) rotate(360deg);
                opacity: 0;
            }
        }

        /* Responsive Design */
        @media (max-width: 1200px) {
            .loading-wrapper {
                grid-template-columns: 1fr;
            }

            .logo-text {
                font-size: 2.8rem;
            }
        }

        @media (max-width: 768px) {

            .loading-stages,
            .finance-stats {
                grid-template-columns: 1fr;
            }

            .system-details {
                flex-wrap: wrap;
                gap: 1.5rem;
            }

            .logo-text {
                font-size: 2.2rem;
            }

            .logo-icon {
                width: 60px;
                height: 60px;
                font-size: 2rem;
            }
        }

        /* Custom Scrollbar */
        .status-console::-webkit-scrollbar {
            width: 6px;
        }

        .status-console::-webkit-scrollbar-track {
            background: rgba(255, 255, 255, 0.05);
            border-radius: 3px;
        }

        .status-console::-webkit-scrollbar-thumb {
            background: var(--primary-blue);
            border-radius: 3px;
        }
    </style>
</head>

<body>
    <!-- Background Animation -->
    <div class="bg-animation">
        <div class="floating-element">
            <i class="fas fa-chart-line" style="font-size: 4rem; color: rgba(59, 130, 246, 0.2);"></i>
        </div>
        <div class="floating-element">
            <i class="fas fa-wallet" style="font-size: 4rem; color: rgba(16, 185, 129, 0.2);"></i>
        </div>
        <div class="floating-element">
            <i class="fas fa-file-invoice-dollar" style="font-size: 4rem; color: rgba(139, 92, 246, 0.2);"></i>
        </div>
        <div class="floating-element">
            <i class="fas fa-balance-scale" style="font-size: 4rem; color: rgba(245, 158, 11, 0.2);"></i>
        </div>
    </div>

    <!-- Financial Flow Animation -->
    <div class="financial-flow">
        <!-- Flow lines will be generated by JavaScript -->
    </div>

    <!-- Particle System -->
    <div class="particle-system" id="particleSystem">
        <!-- Particles will be generated by JavaScript -->
    </div>

    <div class="container">
        <div class="loading-wrapper">
            <!-- Left Panel -->
            <div class="system-info">
                <div class="logo-container">
                    <div class="logo-icon">
                        <i class="fas fa-file-invoice-dollar"></i>
                    </div>
                    <div class="logo-text">Mwambo</div>
                </div>

                <p class="system-tagline">
                    Professional Accounting System<br>
                    Loading your complete financial management solution
                </p>

                <div class="loading-main">
                    <div class="loading-header">
                        <div class="loading-title">
                            <i class="fas fa-spinner fa-spin"></i>
                            System Initialization
                        </div>
                        <div class="loading-percentage" id="percentage">0%</div>
                    </div>

                    <div class="progress-container">
                        <div class="progress-bar" id="progressBar"></div>
                    </div>

                    <!-- Loading Stages -->
                    <div class="loading-stages" id="loadingStages">
                        <!-- Stages will be populated by JavaScript -->
                    </div>

                    <!-- Status Console -->
                    <div class="status-console">
                        <div class="console-header">
                            <i class="fas fa-terminal"></i>
                            <h3>System Log</h3>
                        </div>
                        <div class="console-messages" id="consoleMessages">
                            <!-- Messages will be added by JavaScript -->
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Panel - Visualizations -->
            <div class="visualization-panel">
                <!-- Financial Statistics -->
                <div class="finance-stats">
                    <div class="stat-card stat-1">
                        <div class="stat-header">
                            <div class="stat-icon">
                                <i class="fas fa-arrow-up"></i>
                            </div>
                            <div>
                                <div class="stat-value" id="debitAmount">$0</div>
                                <div class="stat-label">Total Debits</div>
                            </div>
                        </div>
                    </div>

                    <div class="stat-card stat-2">
                        <div class="stat-header">
                            <div class="stat-icon">
                                <i class="fas fa-arrow-down"></i>
                            </div>
                            <div>
                                <div class="stat-value" id="creditAmount">$0</div>
                                <div class="stat-label">Total Credits</div>
                            </div>
                        </div>
                    </div>

                    <div class="stat-card stat-3">
                        <div class="stat-header">
                            <div class="stat-icon">
                                <i class="fas fa-balance-scale"></i>
                            </div>
                            <div>
                                <div class="stat-value" id="balanceAmount">$0</div>
                                <div class="stat-label">Current Balance</div>
                            </div>
                        </div>
                    </div>

                    <div class="stat-card stat-4">
                        <div class="stat-header">
                            <div class="stat-icon">
                                <i class="fas fa-chart-line"></i>
                            </div>
                            <div>
                                <div class="stat-value" id="transactionCount">0</div>
                                <div class="stat-label">Transactions</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Charts Container - UPDATED -->
                <div class="charts-container">
                    <div class="chart-card">
                        <div class="chart-header">
                            <div class="chart-title">Financial Activity</div>
                            <i class="fas fa-chart-bar" style="color: var(--secondary-blue);"></i>
                        </div>
                        <div class="chart-canvas-container">
                            <canvas id="activityChart"></canvas>
                        </div>
                    </div>

                    <div class="chart-card">
                        <div class="chart-header">
                            <div class="chart-title">System Load Distribution</div>
                            <i class="fas fa-microchip" style="color: var(--accent-green);"></i>
                        </div>
                        <div class="chart-canvas-container">
                            <canvas id="systemChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- System Details -->
        <div class="system-details">
            <div class="detail-item">
                <div class="detail-value" id="loadedModules">0</div>
                <div class="detail-label">Modules Loaded</div>
            </div>
            <div class="detail-item">
                <div class="detail-value" id="databaseQueries">0</div>
                <div class="detail-label">DB Queries</div>
            </div>
            <div class="detail-item">
                <div class="detail-value" id="cacheItems">0</div>
                <div class="detail-label">Cache Items</div>
            </div>
            <div class="detail-item">
                <div class="detail-value" id="apiCalls">0</div>
                <div class="detail-label">API Calls</div>
            </div>
        </div>
    </div>

    <!-- Skip Button -->
    <button class="skip-button" id="skipButton" onclick="skipLoading()">
        <i class="fas fa-forward"></i>
        Skip Loading
    </button>

    <script>
        // Initialize variables
        let progress = 0;
        let currentStage = 0;
        let simulationInterval;
        let messageInterval;
        let particleInterval;
        let flowInterval;
        let activityChart, systemChart;

        // BASE_URL for redirects
        const BASE_URL = '<?php echo BASE_URL; ?>';

        // Loading stages configuration
        const loadingStages = [
            {
                icon: 'fas fa-shield-alt',
                title: 'Security Initialization',
                description: 'Encrypting connections and verifying certificates',
                messages: [
                    { type: 'info', content: 'Initializing security protocols...' },
                    { type: 'success', content: 'SSL/TLS encryption activated' },
                    { type: 'info', content: 'Verifying security certificates...' },
                    { type: 'success', content: 'All certificates validated successfully' },
                    { type: 'info', content: 'Setting up firewall rules...' },
                    { type: 'success', content: 'Firewall configured and active' }
                ]
            },
            {
                icon: 'fas fa-database',
                title: 'Database Connection',
                description: 'Establishing secure database connections',
                messages: [
                    { type: 'info', content: 'Connecting to MySQL database...' },
                    { type: 'success', content: 'Database connection established' },
                    { type: 'info', content: 'Loading stored procedures...' },
                    { type: 'success', content: '45 stored procedures loaded' },
                    { type: 'info', content: 'Optimizing query cache...' },
                    { type: 'success', content: 'Query cache optimized (256MB allocated)' }
                ]
            },
            {
                icon: 'fas fa-cogs',
                title: 'Core Modules',
                description: 'Loading essential accounting modules',
                messages: [
                    { type: 'info', content: 'Loading General Ledger module...' },
                    { type: 'success', content: 'General Ledger module loaded' },
                    { type: 'info', content: 'Initializing Accounts Payable...' },
                    { type: 'success', content: 'AP module ready' },
                    { type: 'info', content: 'Loading Accounts Receivable...' },
                    { type: 'success', content: 'AR module active' },
                    { type: 'info', content: 'Setting up Chart of Accounts...' },
                    { type: 'success', content: 'Chart of Accounts loaded (1,250 accounts)' }
                ]
            },
            {
                icon: 'fas fa-chart-bar',
                title: 'Reports Engine',
                description: 'Initializing reporting and analytics',
                messages: [
                    { type: 'info', content: 'Loading financial reporting engine...' },
                    { type: 'success', content: 'Reporting engine initialized' },
                    { type: 'info', content: 'Setting up chart libraries...' },
                    { type: 'success', content: 'Chart.js and D3.js loaded' },
                    { type: 'info', content: 'Compiling report templates...' },
                    { type: 'success', content: '47 report templates compiled' },
                    { type: 'info', content: 'Initializing real-time analytics...' },
                    { type: 'success', content: 'Analytics dashboard ready' }
                ]
            },
            {
                icon: 'fas fa-users',
                title: 'User Management',
                description: 'Loading roles, permissions, and user data',
                messages: [
                    { type: 'info', content: 'Loading user database...' },
                    { type: 'success', content: 'User profiles loaded (342 users)' },
                    { type: 'info', content: 'Setting up role-based access...' },
                    { type: 'success', content: 'RBAC system active (12 roles defined)' },
                    { type: 'info', content: 'Loading department structure...' },
                    { type: 'success', content: '23 departments loaded' }
                ]
            },
            {
                icon: 'fas fa-rocket',
                title: 'Performance Optimization',
                description: 'Final optimizations and cache warming',
                messages: [
                    { type: 'info', content: 'Warming up application cache...' },
                    { type: 'success', content: 'Cache optimized (512 items loaded)' },
                    { type: 'info', content: 'Compressing static assets...' },
                    { type: 'success', content: 'Assets compressed (62% reduction)' },
                    { type: 'info', content: 'Testing API endpoints...' },
                    { type: 'success', content: 'All 128 API endpoints responding' },
                    { type: 'info', content: 'Final system checks...' },
                    { type: 'success', content: 'All systems nominal' }
                ]
            }
        ];

        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function () {
            initializeLoadingStages();
            createParticles();
            createFlowLines();
            initializeCharts();
            startLoadingSimulation();
            startMessageSystem();
            startFinancialSimulation();
            startSystemMetrics();
        });

        // Initialize loading stages display
        function initializeLoadingStages() {
            const stagesContainer = document.getElementById('loadingStages');
            loadingStages.forEach((stage, index) => {
                const stageElement = document.createElement('div');
                stageElement.className = 'stage';
                stageElement.id = `stage-${index}`;
                stageElement.innerHTML = `
                    <div class="stage-icon">
                        <i class="${stage.icon}"></i>
                    </div>
                    <div class="stage-info">
                        <h4>${stage.title}</h4>
                        <p>${stage.description}</p>
                    </div>
                `;
                stagesContainer.appendChild(stageElement);
            });
        }

        // Create particle system
        function createParticles() {
            const particleSystem = document.getElementById('particleSystem');
            const particleCount = 50;

            for (let i = 0; i < particleCount; i++) {
                const particle = document.createElement('div');
                particle.className = 'particle';
                particle.style.left = `${Math.random() * 100}%`;
                particle.style.top = `${Math.random() * 100}%`;
                particle.style.backgroundColor = getRandomColor();
                particle.style.width = `${Math.random() * 4 + 2}px`;
                particle.style.height = particle.style.width;
                particle.style.opacity = Math.random() * 0.5 + 0.2;

                particleSystem.appendChild(particle);

                // Animate particle
                animateParticle(particle);
            }
        }

        // Animate individual particle
        function animateParticle(particle) {
            const duration = Math.random() * 10 + 10;
            const delay = Math.random() * 5;

            particle.style.animation = `
                particleFloat ${duration}s ${delay}s infinite linear
            `;
        }

        // Create financial flow lines
        function createFlowLines() {
            const flowContainer = document.querySelector('.financial-flow');
            const lineCount = 8;

            for (let i = 0; i < lineCount; i++) {
                const line = document.createElement('div');
                line.className = 'flow-line';
                line.style.top = `${Math.random() * 100}%`;
                line.style.width = `${Math.random() * 200 + 100}px`;
                line.style.height = `${Math.random() * 2 + 1}px`;
                line.style.background = `linear-gradient(90deg, transparent, ${getRandomColor()}, transparent)`;
                line.style.animationDelay = `${Math.random() * 5}s`;
                line.style.animationDuration = `${Math.random() * 5 + 3}s`;

                flowContainer.appendChild(line);
            }
        }

        // Initialize charts - FIXED
        function initializeCharts() {
            const ctx1 = document.getElementById('activityChart').getContext('2d');
            const ctx2 = document.getElementById('systemChart').getContext('2d');

            // Activity Chart - FIXED HEIGHT
            activityChart = new Chart(ctx1, {
                type: 'line',
                data: {
                    labels: ['00:00', '04:00', '08:00', '12:00', '16:00', '20:00'],
                    datasets: [{
                        label: 'Financial Transactions',
                        data: [120, 190, 300, 500, 200, 300],
                        borderColor: '#3b82f6',
                        backgroundColor: 'rgba(59, 130, 246, 0.1)',
                        borderWidth: 2,
                        fill: true,
                        tension: 0.4
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false, // IMPORTANT: FIXES RESIZING
                    plugins: {
                        legend: {
                            display: false
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: {
                                color: 'rgba(255, 255, 255, 0.1)'
                            },
                            ticks: {
                                color: '#94a3b8',
                                maxTicksLimit: 5 // FIXED NUMBER OF TICKS
                            }
                        },
                        x: {
                            grid: {
                                color: 'rgba(255, 255, 255, 0.1)'
                            },
                            ticks: {
                                color: '#94a3b8'
                            }
                        }
                    },
                    animation: {
                        duration: 1000, // SMOOTHER ANIMATION
                        easing: 'easeOutQuart'
                    }
                }
            });

            // System Chart - FIXED HEIGHT
            systemChart = new Chart(ctx2, {
                type: 'doughnut',
                data: {
                    labels: ['Database', 'API', 'Cache', 'Security', 'UI'],
                    datasets: [{
                        data: [30, 20, 15, 25, 10],
                        backgroundColor: [
                            '#3b82f6',
                            '#10b981',
                            '#8b5cf6',
                            '#f59e0b',
                            '#ef4444'
                        ],
                        borderWidth: 0
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false, // IMPORTANT: FIXES RESIZING
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                color: '#94a3b8',
                                padding: 20,
                                boxWidth: 12,
                                font: {
                                    size: 11
                                }
                            }
                        }
                    },
                    animation: {
                        animateScale: true,
                        animateRotate: true
                    }
                }
            });

            // Force charts to maintain size
            window.addEventListener('resize', function () {
                activityChart.resize();
                systemChart.resize();
            });
        }

        // Start loading simulation
        function startLoadingSimulation() {
            simulationInterval = setInterval(() => {
                if (progress >= 100) {
                    completeLoading();
                    return;
                }

                // Increment progress
                progress += Math.random() * 2 + 0.5;
                if (progress > 100) progress = 100;

                // Update progress bar
                document.getElementById('progressBar').style.width = `${progress}%`;
                document.getElementById('percentage').textContent = `${Math.floor(progress)}%`;

                // Update current stage
                const stageIndex = Math.floor(progress / (100 / loadingStages.length));
                if (stageIndex !== currentStage) {
                    updateStage(stageIndex);
                }

                // Update financial numbers
                updateFinancialNumbers();

                // Update charts (but don't cause resize)
                updateChartsSmoothly();

            }, 100);
        }

        // Update current stage
        function updateStage(stageIndex) {
            // Mark previous stage as completed
            if (currentStage >= 0) {
                const prevStage = document.getElementById(`stage-${currentStage}`);
                prevStage.classList.remove('active');
                prevStage.classList.add('completed');
            }

            // Activate new stage
            currentStage = stageIndex;
            if (currentStage < loadingStages.length) {
                const currentStageElement = document.getElementById(`stage-${currentStage}`);
                currentStageElement.classList.add('active');
            }
        }

        // Start message system
        function startMessageSystem() {
            let stageMessageIndex = 0;
            let currentStageIndex = 0;

            messageInterval = setInterval(() => {
                if (currentStageIndex >= loadingStages.length) {
                    clearInterval(messageInterval);
                    return;
                }

                const stage = loadingStages[currentStageIndex];
                if (stageMessageIndex < stage.messages.length) {
                    addConsoleMessage(stage.messages[stageMessageIndex]);
                    stageMessageIndex++;
                } else {
                    currentStageIndex++;
                    stageMessageIndex = 0;
                }

            }, 1500);
        }

        // Add message to console
        function addConsoleMessage(message) {
            const consoleMessages = document.getElementById('consoleMessages');
            const messageElement = document.createElement('div');
            messageElement.className = 'console-message';

            const time = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
            const messageTypeClass = `message-${message.type}`;

            messageElement.innerHTML = `
                <span class="message-time">${time}</span>
                <span class="message-content ${messageTypeClass}">${message.content}</span>
            `;

            consoleMessages.appendChild(messageElement);
            consoleMessages.scrollTop = consoleMessages.scrollHeight;

            // Limit messages to 20
            if (consoleMessages.children.length > 20) {
                consoleMessages.removeChild(consoleMessages.firstChild);
            }
        }

        // Start financial simulation
        function startFinancialSimulation() {
            setInterval(() => {
                updateFinancialNumbers();
            }, 2000);
        }

        // Update financial numbers
        function updateFinancialNumbers() {
            const debit = document.getElementById('debitAmount');
            const credit = document.getElementById('creditAmount');
            const balance = document.getElementById('balanceAmount');
            const transactions = document.getElementById('transactionCount');

            // Simulate growing numbers
            const baseDebit = 125000 + progress * 2500;
            const baseCredit = 98000 + progress * 2300;
            const variation = Math.sin(Date.now() / 5000) * 500;

            debit.textContent = `$${formatNumber(baseDebit + variation)}`;
            credit.textContent = `$${formatNumber(baseCredit - variation)}`;
            balance.textContent = `$${formatNumber(baseDebit - baseCredit + variation * 2)}`;
            transactions.textContent = formatNumber(1250 + progress * 25);
        }

        // Update charts smoothly without causing resize
        function updateChartsSmoothly() {
            // Update activity chart - only data, no resize
            if (activityChart) {
                const newData = activityChart.data.datasets[0].data;
                const lastValue = newData[newData.length - 1] || 0;
                const newValue = Math.max(100, Math.min(600, lastValue + (Math.random() * 100 - 50)));

                newData.push(newValue);
                if (newData.length > 6) newData.shift();

                activityChart.update('none'); // 'none' prevents resize
            }

            // Update system chart - smooth rotation
            if (systemChart) {
                const systemData = systemChart.data.datasets[0].data;
                systemData.forEach((value, index) => {
                    const change = (Math.random() * 0.5 - 0.25);
                    systemData[index] = Math.max(5, Math.min(40, value + change));
                });

                // Normalize to 100%
                const total = systemData.reduce((a, b) => a + b, 0);
                systemData.forEach((value, index) => {
                    systemData[index] = (value / total) * 100;
                });

                systemChart.update('none'); // 'none' prevents resize
            }
        }

        // Start system metrics
        function startSystemMetrics() {
            setInterval(() => {
                document.getElementById('loadedModules').textContent =
                    Math.floor(progress / 100 * 42);
                document.getElementById('databaseQueries').textContent =
                    formatNumber(1250 + progress * 15);
                document.getElementById('cacheItems').textContent =
                    formatNumber(256 + progress * 3);
                document.getElementById('apiCalls').textContent =
                    formatNumber(89 + progress * 2);
            }, 1000);
        }

        // Complete loading
        function completeLoading() {
            clearInterval(simulationInterval);
            clearInterval(messageInterval);

            // Final updates
            document.getElementById('progressBar').style.width = '100%';
            document.getElementById('percentage').textContent = '100%';

            // Mark all stages as completed
            for (let i = 0; i < loadingStages.length; i++) {
                const stage = document.getElementById(`stage-${i}`);
                stage.classList.remove('active');
                stage.classList.add('completed');
            }

            // Add final messages
            addConsoleMessage({ type: 'success', content: '✓ System initialization complete!' });
            addConsoleMessage({ type: 'success', content: '✓ All modules loaded successfully' });
            addConsoleMessage({ type: 'success', content: '✓ Accounting system ready for use' });
            addConsoleMessage({ type: 'info', content: 'Redirecting to dashboard in 3 seconds...' });

            // Update button
            const skipButton = document.getElementById('skipButton');
            skipButton.innerHTML = '<i class="fas fa-check"></i> Enter System';
            skipButton.onclick = () => window.location.href = BASE_URL + 'dashboard/dashboard.php';

            // Redirect after delay
            setTimeout(() => {
                window.location.href = BASE_URL + 'dashboard/dashboard.php';
            }, 3000);
        }

        // Skip loading
        function skipLoading() {
            if (progress < 100) {
                progress = 100;
                completeLoading();
            }
        }

        // Utility functions
        function getRandomColor() {
            const colors = ['#3b82f6', '#10b981', '#8b5cf6', '#f59e0b', '#ef4444'];
            return colors[Math.floor(Math.random() * colors.length)];
        }

        function formatNumber(num) {
            return new Intl.NumberFormat('en-US').format(Math.floor(num));
        }

        // Add keyboard shortcuts
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                skipLoading();
            }
            if (e.key === ' ') {
                // Pause/resume animation (for demonstration)
                if (simulationInterval) {
                    clearInterval(simulationInterval);
                    clearInterval(messageInterval);
                    simulationInterval = null;
                    messageInterval = null;
                } else {
                    startLoadingSimulation();
                    startMessageSystem();
                }
            }
        });
    </script>
</body>

</html>