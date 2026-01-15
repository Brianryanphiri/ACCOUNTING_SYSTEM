<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

// Get loan ID from URL
$loan_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if (!$loan_id) {
    header("Location: loan_applications.php?error=no_loan_id");
    exit;
}

// Get user information
$user_id = $_SESSION['user_id'];

// Fetch loan details with employee information
try {
    $stmt = $conn->prepare("
        SELECT 
            el.*,
            e.employee_code,
            e.first_name,
            e.last_name,
            e.basic_salary,
            e.department_id,
            e.position_title,
            e.work_email,
            e.personal_phone,
            d.department_name,
            u.username as approved_by_name
        FROM employee_loans el
        JOIN employees e ON el.employee_id = e.id
        LEFT JOIN departments d ON e.department_id = d.id
        LEFT JOIN users u ON el.approved_by = u.id
        WHERE el.id = ?
    ");
    $stmt->bind_param("i", $loan_id);
    $stmt->execute();
    $loan = $stmt->get_result()->fetch_assoc();
    
    if (!$loan) {
        header("Location: loan_applications.php?error=loan_not_found");
        exit;
    }
} catch (Exception $e) {
    header("Location: loan_applications.php?error=database_error");
    exit;
}

// Calculate repayment schedule
function calculateRepaymentSchedule($loan_amount, $interest_rate, $repayment_months, $start_date) {
    $schedule = [];
    $balance = $loan_amount + ($loan_amount * $interest_rate * $repayment_months / 1200);
    $monthly_payment = $balance / $repayment_months;
    
    $current_date = new DateTime($start_date);
    
    for ($i = 1; $i <= $repayment_months; $i++) {
        $schedule[] = [
            'installment_no' => $i,
            'due_date' => $current_date->format('Y-m-d'),
            'amount_due' => round($monthly_payment, 2),
            'principal' => round($loan_amount / $repayment_months, 2),
            'interest' => round(($loan_amount * $interest_rate / 1200), 2),
            'balance_remaining' => round($balance - ($monthly_payment * $i), 2)
        ];
        $current_date->modify('+1 month');
    }
    
    return $schedule;
}

$repayment_schedule = calculateRepaymentSchedule(
    $loan['loan_amount'],
    $loan['interest_rate'],
    $loan['repayment_months'],
    $loan['loan_date']
);

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['approve_loan'])) {
        try {
            $stmt = $conn->prepare("
                UPDATE employee_loans 
                SET status = 'Approved', 
                    approved_by = ?, 
                    approved_date = CURDATE() 
                WHERE id = ? AND status = 'Pending'
            ");
            $stmt->bind_param("ii", $user_id, $loan_id);
            if ($stmt->execute()) {
                header("Location: loan_details.php?id=$loan_id&success=loan_approved");
                exit;
            }
        } catch (Exception $e) {
            $error = "Failed to approve loan: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['reject_loan'])) {
        try {
            $stmt = $conn->prepare("
                UPDATE employee_loans 
                SET status = 'Rejected' 
                WHERE id = ? AND status = 'Pending'
            ");
            $stmt->bind_param("i", $loan_id);
            if ($stmt->execute()) {
                header("Location: loan_details.php?id=$loan_id&success=loan_rejected");
                exit;
            }
        } catch (Exception $e) {
            $error = "Failed to reject loan: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['disburse_loan'])) {
        try {
            $stmt = $conn->prepare("
                UPDATE employee_loans 
                SET status = 'Active' 
                WHERE id = ? AND status = 'Approved'
            ");
            $stmt->bind_param("i", $loan_id);
            if ($stmt->execute()) {
                header("Location: loan_details.php?id=$loan_id&success=loan_disbursed");
                exit;
            }
        } catch (Exception $e) {
            $error = "Failed to disburse loan: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['mark_as_paid'])) {
        try {
            $stmt = $conn->prepare("
                UPDATE employee_loans 
                SET status = 'Paid',
                    balance = 0,
                    completed_date = CURDATE()
                WHERE id = ? AND status = 'Active'
            ");
            $stmt->bind_param("i", $loan_id);
            if ($stmt->execute()) {
                header("Location: loan_details.php?id=$loan_id&success=loan_paid");
                exit;
            }
        } catch (Exception $e) {
            $error = "Failed to mark as paid: " . $e->getMessage();
        }
    }
}

$page_title = "Loan Details - " . $loan['employee_code'];
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $page_title ?> - AccuFlow</title>
    
    <!-- Tailwind CSS -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f4ff 0%, #e8edff 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Cpath d='M60 15 L105 60 L60 105 L15 60 Z' fill='none' stroke='%23667eea' stroke-width='1.5'/%3E%3Ccircle cx='60' cy='60' r='20' fill='none' stroke='%2310b981' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        .info-card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            border-left: 6px solid transparent;
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        .info-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.1), transparent);
            border-radius: 0 20px 0 0;
        }

        .status-badge {
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
        }

        .status-pending { background: #fef3c7; color: #92400e; border-left: 4px solid #f59e0b; }
        .status-approved { background: #d1fae5; color: #065f46; border-left: 4px solid #10b981; }
        .status-active { background: #dbeafe; color: #1e40af; border-left: 4px solid #3b82f6; }
        .status-rejected { background: #fee2e2; color: #991b1b; border-left: 4px solid #ef4444; }
        .status-paid { background: #f3e8ff; color: #5b21b6; border-left: 4px solid #8b5cf6; }

        .stat-box {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            border: 1px solid #e5e7eb;
            transition: all 0.3s ease;
        }

        .stat-box:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }

        .timeline {
            position: relative;
            padding-left: 30px;
        }

        .timeline::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            width: 2px;
            background: #e5e7eb;
        }

        .timeline-item {
            position: relative;
            margin-bottom: 20px;
            padding-left: 20px;
        }

        .timeline-item::before {
            content: '';
            position: absolute;
            left: -31px;
            top: 5px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #667eea;
            border: 3px solid white;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.2);
        }

        .timeline-item.completed::before {
            background: #10b981;
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.2);
        }

        .repayment-schedule {
            border-collapse: separate;
            border-spacing: 0;
            width: 100%;
        }

        .repayment-schedule th {
            background: #f8fafc;
            padding: 12px;
            font-weight: 600;
            color: #4b5563;
            border-bottom: 2px solid #e5e7eb;
            text-align: left;
        }

        .repayment-schedule td {
            padding: 12px;
            border-bottom: 1px solid #e5e7eb;
        }

        .repayment-schedule tr:hover {
            background: #f9fafb;
        }

        .action-btn {
            padding: 10px 20px;
            border-radius: 10px;
            font-weight: 500;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .action-btn-approve {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
        }

        .action-btn-reject {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white;
        }

        .action-btn-disburse {
            background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
            color: white;
        }

        .action-btn-paid {
            background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
            color: white;
        }

        .action-btn-print {
            background: linear-gradient(135deg, #6b7280 0%, #4b5563 100%);
            color: white;
        }

        .action-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.15);
            opacity: 0.95;
        }

        .info-label {
            font-size: 12px;
            color: #6b7280;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .info-value {
            font-size: 16px;
            color: #1f2937;
            font-weight: 600;
        }

        .section-title {
            font-size: 18px;
            font-weight: 700;
            color: #374151;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .section-title i {
            color: #667eea;
        }
    </style>
</head>

<body class="py-8">
    <div class="container mx-auto px-4 max-w-7xl">
        <!-- Header Section -->
        <div class="flex flex-col md:flex-row md:items-center justify-between mb-8">
            <div>
                <div class="flex items-center gap-3 mb-2">
                    <a href="loan_applications.php" 
                       class="text-blue-600 hover:text-blue-800 flex items-center gap-2">
                        <i class="fas fa-arrow-left"></i>
                        <span class="text-sm">Back to Loans</span>
                    </a>
                    <span class="text-gray-400">/</span>
                    <h1 class="text-2xl font-bold text-gray-800">Loan Details</h1>
                </div>
                <p class="text-gray-600">View and manage loan application #LOAN-<?= str_pad($loan_id, 5, '0', STR_PAD_LEFT) ?></p>
            </div>
            <div class="flex gap-3 mt-4 md:mt-0">
                <button onclick="window.print()" 
                        class="action-btn action-btn-print">
                    <i class="fas fa-print"></i>
                    Print Details
                </button>
                <a href="loan_management.php" 
                   class="action-btn action-btn-disburse">
                    <i class="fas fa-calendar-alt"></i>
                    Manage Repayments
                </a>
            </div>
        </div>

        <!-- Success/Error Messages -->
        <?php if (isset($_GET['success'])): ?>
            <div class="mb-6 p-4 bg-green-50 border border-green-200 rounded-lg">
                <div class="flex items-center">
                    <i class="fas fa-check-circle text-green-600 mr-3"></i>
                    <p class="text-green-700 font-medium">
                        <?php
                        switch ($_GET['success']) {
                            case 'loan_approved':
                                echo 'Loan has been approved successfully!';
                                break;
                            case 'loan_rejected':
                                echo 'Loan has been rejected.';
                                break;
                            case 'loan_disbursed':
                                echo 'Loan has been disbursed successfully!';
                                break;
                            case 'loan_paid':
                                echo 'Loan marked as fully paid!';
                                break;
                            default:
                                echo 'Action completed successfully!';
                        }
                        ?>
                    </p>
                </div>
            </div>
        <?php endif; ?>

        <?php if (isset($error)): ?>
            <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-lg">
                <div class="flex items-center">
                    <i class="fas fa-exclamation-circle text-red-600 mr-3"></i>
                    <p class="text-red-700 font-medium"><?= htmlspecialchars($error) ?></p>
                </div>
            </div>
        <?php endif; ?>

        <!-- Main Content Grid -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
            <!-- Left Column: Loan & Employee Info -->
            <div class="lg:col-span-2 space-y-6">
                <!-- Loan Status & Actions Card -->
                <div class="info-card p-6">
                    <div class="flex flex-col md:flex-row md:items-center justify-between mb-6">
                        <div>
                            <div class="flex items-center gap-4 mb-2">
                                <span class="status-badge status-<?= strtolower($loan['status']) ?>">
                                    <i class="fas fa-circle mr-2" style="font-size: 8px;"></i>
                                    <?= htmlspecialchars($loan['status']) ?>
                                </span>
                                <span class="text-gray-500">•</span>
                                <span class="text-gray-600">
                                    <i class="fas fa-calendar-alt mr-1"></i>
                                    Applied: <?= date('M d, Y', strtotime($loan['created_at'])) ?>
                                </span>
                            </div>
                            <h2 class="text-xl font-bold text-gray-800">
                                <?= htmlspecialchars($loan['loan_type']) ?> Loan - 
                                <?= htmlspecialchars($loan['first_name'] . ' ' . $loan['last_name']) ?>
                            </h2>
                        </div>
                        
                        <!-- Action Buttons -->
                        <div class="flex flex-wrap gap-3 mt-4 md:mt-0">
                            <?php if ($loan['status'] === 'Pending'): ?>
                                <form method="POST" class="inline">
                                    <button type="submit" name="approve_loan" 
                                            class="action-btn action-btn-approve">
                                        <i class="fas fa-check"></i> Approve
                                    </button>
                                </form>
                                <form method="POST" class="inline">
                                    <button type="submit" name="reject_loan" 
                                            class="action-btn action-btn-reject">
                                        <i class="fas fa-times"></i> Reject
                                    </button>
                                </form>
                            <?php elseif ($loan['status'] === 'Approved'): ?>
                                <form method="POST" class="inline">
                                    <button type="submit" name="disburse_loan" 
                                            class="action-btn action-btn-disburse">
                                        <i class="fas fa-money-check-alt"></i> Disburse
                                    </button>
                                </form>
                            <?php elseif ($loan['status'] === 'Active' && $loan['balance'] > 0): ?>
                                <form method="POST" class="inline">
                                    <button type="submit" name="mark_as_paid" 
                                            class="action-btn action-btn-paid">
                                        <i class="fas fa-check-double"></i> Mark as Paid
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Loan Statistics -->
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
                        <div class="stat-box">
                            <div class="info-label">Loan Amount</div>
                            <div class="info-value text-blue-600 text-xl">
                                MWK <?= number_format($loan['loan_amount'], 2) ?>
                            </div>
                        </div>
                        <div class="stat-box">
                            <div class="info-label">Interest Rate</div>
                            <div class="info-value text-green-600 text-xl">
                                <?= number_format($loan['interest_rate'], 2) ?>%
                            </div>
                        </div>
                        <div class="stat-box">
                            <div class="info-label">Monthly Payment</div>
                            <div class="info-value text-purple-600 text-xl">
                                MWK <?= number_format($loan['monthly_installment'], 2) ?>
                            </div>
                        </div>
                        <div class="stat-box">
                            <div class="info-label">Remaining Balance</div>
                            <div class="info-value text-orange-600 text-xl">
                                MWK <?= number_format($loan['balance'], 2) ?>
                            </div>
                        </div>
                    </div>

                    <!-- Loan Details -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <div class="section-title">
                                <i class="fas fa-info-circle"></i>
                                Loan Information
                            </div>
                            <div class="space-y-3">
                                <div>
                                    <div class="info-label">Loan Type</div>
                                    <div class="info-value"><?= htmlspecialchars($loan['loan_type']) ?></div>
                                </div>
                                <div>
                                    <div class="info-label">Total Amount</div>
                                    <div class="info-value">MWK <?= number_format($loan['total_amount'], 2) ?></div>
                                </div>
                                <div>
                                    <div class="info-label">Repayment Period</div>
                                    <div class="info-value"><?= $loan['repayment_months'] ?> months</div>
                                </div>
                                <div>
                                    <div class="info-label">Start Date</div>
                                    <div class="info-value"><?= date('M d, Y', strtotime($loan['loan_date'])) ?></div>
                                </div>
                                <?php if ($loan['approved_by_name']): ?>
                                    <div>
                                        <div class="info-label">Approved By</div>
                                        <div class="info-value"><?= htmlspecialchars($loan['approved_by_name']) ?></div>
                                    </div>
                                    <div>
                                        <div class="info-label">Approval Date</div>
                                        <div class="info-value"><?= date('M d, Y', strtotime($loan['approved_date'])) ?></div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div>
                            <div class="section-title">
                                <i class="fas fa-user-tie"></i>
                                Employee Information
                            </div>
                            <div class="space-y-3">
                                <div>
                                    <div class="info-label">Employee Code</div>
                                    <div class="info-value"><?= htmlspecialchars($loan['employee_code']) ?></div>
                                </div>
                                <div>
                                    <div class="info-label">Full Name</div>
                                    <div class="info-value"><?= htmlspecialchars($loan['first_name'] . ' ' . $loan['last_name']) ?></div>
                                </div>
                                <div>
                                    <div class="info-label">Department</div>
                                    <div class="info-value"><?= htmlspecialchars($loan['department_name'] ?? 'N/A') ?></div>
                                </div>
                                <div>
                                    <div class="info-label">Position</div>
                                    <div class="info-value"><?= htmlspecialchars($loan['position_title']) ?></div>
                                </div>
                                <div>
                                    <div class="info-label">Basic Salary</div>
                                    <div class="info-value">MWK <?= number_format($loan['basic_salary'], 2) ?></div>
                                </div>
                                <div>
                                    <div class="info-label">Contact</div>
                                    <div class="info-value"><?= htmlspecialchars($loan['personal_phone']) ?></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Repayment Schedule -->
                <div class="info-card p-6">
                    <div class="section-title">
                        <i class="fas fa-calendar-alt"></i>
                        Repayment Schedule
                    </div>
                    <div class="overflow-x-auto">
                        <table class="repayment-schedule">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Due Date</th>
                                    <th>Principal</th>
                                    <th>Interest</th>
                                    <th>Amount Due</th>
                                    <th>Balance</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($repayment_schedule as $installment): ?>
                                    <?php
                                    $is_past = strtotime($installment['due_date']) < time();
                                    $status_class = $is_past ? 'text-red-600' : 'text-green-600';
                                    $status_icon = $is_past ? 'fa-times-circle' : 'fa-clock';
                                    ?>
                                    <tr>
                                        <td class="font-medium"><?= $installment['installment_no'] ?></td>
                                        <td>
                                            <i class="fas fa-calendar-day text-gray-400 mr-2"></i>
                                            <?= date('M d, Y', strtotime($installment['due_date'])) ?>
                                        </td>
                                        <td class="font-medium">MWK <?= number_format($installment['principal'], 2) ?></td>
                                        <td class="text-orange-600">MWK <?= number_format($installment['interest'], 2) ?></td>
                                        <td class="font-bold text-blue-600">MWK <?= number_format($installment['amount_due'], 2) ?></td>
                                        <td class="text-gray-600">MWK <?= number_format($installment['balance_remaining'], 2) ?></td>
                                        <td class="<?= $status_class ?>">
                                            <i class="fas <?= $status_icon ?> mr-1"></i>
                                            <?= $is_past ? 'Overdue' : 'Pending' ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Right Column: Timeline & Notes -->
            <div class="space-y-6">
                <!-- Loan Timeline -->
                <div class="info-card p-6">
                    <div class="section-title">
                        <i class="fas fa-history"></i>
                        Loan Timeline
                    </div>
                    <div class="timeline">
                        <div class="timeline-item <?= $loan['created_at'] ? 'completed' : '' ?>">
                            <div class="font-medium text-gray-800">Application Submitted</div>
                            <div class="text-sm text-gray-500">
                                <?= date('M d, Y H:i', strtotime($loan['created_at'])) ?>
                            </div>
                        </div>
                        
                        <?php if ($loan['approved_date']): ?>
                            <div class="timeline-item completed">
                                <div class="font-medium text-gray-800">Loan Approved</div>
                                <div class="text-sm text-gray-500">
                                    <?= date('M d, Y', strtotime($loan['approved_date'])) ?>
                                    <?php if ($loan['approved_by_name']): ?>
                                        <br>By: <?= htmlspecialchars($loan['approved_by_name']) ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($loan['status'] === 'Active' || $loan['status'] === 'Paid'): ?>
                            <div class="timeline-item <?= $loan['status'] === 'Active' ? '' : 'completed' ?>">
                                <div class="font-medium text-gray-800">Loan Disbursed</div>
                                <div class="text-sm text-gray-500">
                                    <?= date('M d, Y', strtotime($loan['loan_date'])) ?>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($loan['status'] === 'Paid' && $loan['completed_date']): ?>
                            <div class="timeline-item completed">
                                <div class="font-medium text-gray-800">Loan Fully Paid</div>
                                <div class="text-sm text-gray-500">
                                    <?= date('M d, Y', strtotime($loan['completed_date'])) ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Loan Notes -->
                <div class="info-card p-6">
                    <div class="section-title">
                        <i class="fas fa-sticky-note"></i>
                        Loan Notes & Purpose
                    </div>
                    <div class="bg-gray-50 p-4 rounded-lg">
                        <div class="text-gray-700 whitespace-pre-line">
                            <?= nl2br(htmlspecialchars($loan['notes'] ?? 'No notes provided')) ?>
                        </div>
                    </div>
                </div>

                <!-- Quick Actions -->
                <div class="info-card p-6">
                    <div class="section-title">
                        <i class="fas fa-bolt"></i>
                        Quick Actions
                    </div>
                    <div class="space-y-3">
                        <a href="manual_payment.php?loan_id=<?= $loan_id ?>" 
                           class="flex items-center p-3 bg-blue-50 hover:bg-blue-100 rounded-lg transition-colors">
                            <div class="w-10 h-10 rounded-lg bg-blue-100 flex items-center justify-center mr-3">
                                <i class="fas fa-money-check-alt text-blue-600"></i>
                            </div>
                            <div>
                                <div class="font-medium text-gray-800">Record Payment</div>
                                <div class="text-sm text-gray-500">Enter manual repayment</div>
                            </div>
                        </a>
                        
                        <button onclick="downloadLoanAgreement()"
                                class="flex items-center p-3 bg-purple-50 hover:bg-purple-100 rounded-lg transition-colors w-full text-left">
                            <div class="w-10 h-10 rounded-lg bg-purple-100 flex items-center justify-center mr-3">
                                <i class="fas fa-file-contract text-purple-600"></i>
                            </div>
                            <div>
                                <div class="font-medium text-gray-800">Download Agreement</div>
                                <div class="text-sm text-gray-500">Generate loan contract</div>
                            </div>
                        </button>
                        
                        <a href="mailto:<?= htmlspecialchars($loan['work_email']) ?>?subject=Loan%20Application%20Update" 
                           class="flex items-center p-3 bg-green-50 hover:bg-green-100 rounded-lg transition-colors">
                            <div class="w-10 h-10 rounded-lg bg-green-100 flex items-center justify-center mr-3">
                                <i class="fas fa-envelope text-green-600"></i>
                            </div>
                            <div>
                                <div class="font-medium text-gray-800">Email Employee</div>
                                <div class="text-sm text-gray-500">Send status update</div>
                            </div>
                        </a>
                    </div>
                </div>

                <!-- Loan Summary -->
                <div class="info-card p-6 bg-gradient-to-br from-blue-500 to-purple-600 text-white">
                    <div class="section-title text-white">
                        <i class="fas fa-chart-pie"></i>
                        Loan Summary
                    </div>
                    <div class="space-y-3">
                        <div class="flex justify-between">
                            <span>Total Loan Amount:</span>
                            <span class="font-bold">MWK <?= number_format($loan['total_amount'], 2) ?></span>
                        </div>
                        <div class="flex justify-between">
                            <span>Monthly Deduction:</span>
                            <span class="font-bold">MWK <?= number_format($loan['monthly_installment'], 2) ?></span>
                        </div>
                        <div class="flex justify-between">
                            <span>% of Salary:</span>
                            <span class="font-bold">
                                <?php 
                                $salary_percentage = $loan['basic_salary'] > 0 ? 
                                    round(($loan['monthly_installment'] / $loan['basic_salary']) * 100, 1) : 0;
                                echo $salary_percentage . '%';
                                ?>
                            </span>
                        </div>
                        <div class="flex justify-between">
                            <span>Completion Date:</span>
                            <?php
                            $completion_date = new DateTime($loan['loan_date']);
                            $completion_date->modify('+' . $loan['repayment_months'] . ' months');
                            ?>
                            <span class="font-bold"><?= $completion_date->format('M d, Y') ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Footer Actions -->
        <div class="flex justify-between items-center mt-8 pt-6 border-t border-gray-200">
            <div class="text-sm text-gray-500">
                <i class="fas fa-info-circle mr-2"></i>
                Loan ID: <span class="font-mono">LOAN-<?= str_pad($loan_id, 5, '0', STR_PAD_LEFT) ?></span>
                • Last updated: <?= date('M d, Y H:i', strtotime($loan['updated_at'])) ?>
            </div>
            <div class="flex gap-3">
                <a href="loan_applications.php" 
                   class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                    <i class="fas fa-list mr-2"></i> Back to List
                </a>
                <?php if ($loan['status'] === 'Pending'): ?>
                    <form method="POST" class="inline">
                        <button type="submit" name="reject_loan" 
                                class="px-4 py-2 bg-red-50 text-red-700 border border-red-200 rounded-lg hover:bg-red-100 transition-colors">
                            <i class="fas fa-times mr-2"></i> Reject Loan
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        function downloadLoanAgreement() {
            // This would typically generate a PDF or document
            alert('Loan agreement generation would start here. In a real app, this would generate a PDF with all loan details.');
            // window.location.href = 'generate_loan_agreement.php?id=<?= $loan_id ?>';
        }

        // Print styling
        function beforePrint() {
            document.body.classList.add('print-mode');
        }

        function afterPrint() {
            document.body.classList.remove('print-mode');
        }

        if (window.matchMedia) {
            const mediaQueryList = window.matchMedia('print');
            mediaQueryList.addListener((mql) => {
                if (mql.matches) {
                    beforePrint();
                } else {
                    afterPrint();
                }
            });
        }

        window.onbeforeprint = beforePrint;
        window.onafterprint = afterPrint;
    </script>
</body>

</html>