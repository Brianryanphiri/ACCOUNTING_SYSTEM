<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $employee_id = $_POST['employee_id'] ?? 0;
    $payroll_id = $_POST['payroll_id'] ?? 0;
    $period = $_POST['period'] ?? date('Y-m');
    $change_reason = $_POST['change_reason'] ?? '';

    // Get all form data
    $data = [
        'housing_allowance' => $_POST['housing_allowance'] ?? 0,
        'transport_allowance' => $_POST['transport_allowance'] ?? 0,
        'medical_allowance' => $_POST['medical_allowance'] ?? 0,
        'other_allowance' => $_POST['other_allowance'] ?? 0,
        'overtime_hours' => $_POST['overtime_hours'] ?? 0,
        'overtime_rate' => $_POST['overtime_rate'] ?? 0,
        'overtime_amount' => $_POST['overtime_amount'] ?? 0,
        'bonus_amount' => $_POST['bonus_amount'] ?? 0,
        'commission_amount' => $_POST['commission_amount'] ?? 0,
        'paye_tax' => $_POST['paye_tax'] ?? 0,
        'pension_deduction' => $_POST['pension_deduction'] ?? 0,
        'loan_deduction' => $_POST['loan_deduction'] ?? 0,
        'advance_deduction' => $_POST['advance_deduction'] ?? 0,
        'other_deduction' => $_POST['other_deduction'] ?? 0,
        'special_adjustment' => $_POST['special_adjustment'] ?? '',
        'deduction_notes' => $_POST['deduction_notes'] ?? '',
        'tax_method' => $_POST['tax_method'] ?? 'manual',
        'approval_required' => $_POST['approval_required'] ?? 'no'
    ];

    // Calculate totals
    $total_allowances = $data['housing_allowance'] + $data['transport_allowance'] +
        $data['medical_allowance'] + $data['other_allowance'];

    // Get basic salary from employee record
    $stmt = $conn->prepare("SELECT basic_salary FROM employees WHERE id = ?");
    $stmt->bind_param("i", $employee_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $employee = $result->fetch_assoc();
    $basic_salary = $employee['basic_salary'] ?? 0;

    // Calculate gross pay
    $gross_pay = $basic_salary + $total_allowances + $data['overtime_amount'] +
        $data['bonus_amount'] + $data['commission_amount'];

    // Calculate total deductions
    $total_deductions = $data['paye_tax'] + $data['pension_deduction'] +
        $data['loan_deduction'] + $data['advance_deduction'] +
        $data['other_deduction'];

    // Calculate net pay
    $net_pay = $gross_pay - $total_deductions;

    // Generate payroll period ID
    list($year, $month) = explode('-', $period);
    $payroll_period_id = 'PR-' . $year . '-' . str_pad($month, 2, '0', STR_PAD_LEFT) .
        '-' . str_pad($employee_id, 4, '0', STR_PAD_LEFT);

    // Check if record exists
    if ($payroll_id > 0) {
        // Update existing record
        $stmt = $conn->prepare("
            UPDATE payroll_records SET
                housing_allowance = ?,
                transport_allowance = ?,
                medical_allowance = ?,
                other_allowance = ?,
                overtime_hours = ?,
                overtime_rate = ?,
                overtime_amount = ?,
                bonus_amount = ?,
                commission_amount = ?,
                gross_pay = ?,
                paye_tax = ?,
                pension_deduction = ?,
                loan_deduction = ?,
                advance_deduction = ?,
                other_deduction = ?,
                total_deductions = ?,
                net_pay = ?,
                notes = CONCAT(COALESCE(notes, ''), ' | Adjustment: ', ?, ' Reason: ', ?),
                payment_status = CASE WHEN ? = 'yes' THEN 'Pending' ELSE payment_status END,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");

        $notes = $data['special_adjustment'] . ' ' . $data['deduction_notes'];
        $stmt->bind_param(
            "ddddddddddddddddsssi",
            $data['housing_allowance'],
            $data['transport_allowance'],
            $data['medical_allowance'],
            $data['other_allowance'],
            $data['overtime_hours'],
            $data['overtime_rate'],
            $data['overtime_amount'],
            $data['bonus_amount'],
            $data['commission_amount'],
            $gross_pay,
            $data['paye_tax'],
            $data['pension_deduction'],
            $data['loan_deduction'],
            $data['advance_deduction'],
            $data['other_deduction'],
            $total_deductions,
            $net_pay,
            $notes,
            $change_reason,
            $data['approval_required'],
            $payroll_id
        );
    } else {
        // Insert new record
        $stmt = $conn->prepare("
            INSERT INTO payroll_records (
                payroll_period_id, employee_id, payroll_month, payroll_year,
                pay_period_start, pay_period_end, pay_date,
                basic_salary, housing_allowance, transport_allowance,
                medical_allowance, other_allowance, overtime_hours,
                overtime_rate, overtime_amount, bonus_amount,
                commission_amount, gross_pay, paye_tax,
                pension_deduction, loan_deduction, advance_deduction,
                other_deduction, total_deductions, net_pay,
                payment_method, payment_status, notes,
                created_by, created_at
            ) VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                'Bank Transfer', 'Draft', ?, ?, CURRENT_TIMESTAMP
            )
        ");

        $pay_period_start = date('Y-m-01', strtotime($period));
        $pay_period_end = date('Y-m-t', strtotime($period));
        $pay_date = date('Y-m-05', strtotime($period . ' +1 month'));
        $notes = $data['special_adjustment'] . ' ' . $data['deduction_notes'];

        $stmt->bind_param(
            "siiisssddddddddddddddddssi",
            $payroll_period_id,
            $employee_id,
            $month,
            $year,
            $pay_period_start,
            $pay_period_end,
            $pay_date,
            $basic_salary,
            $data['housing_allowance'],
            $data['transport_allowance'],
            $data['medical_allowance'],
            $data['other_allowance'],
            $data['overtime_hours'],
            $data['overtime_rate'],
            $data['overtime_amount'],
            $data['bonus_amount'],
            $data['commission_amount'],
            $gross_pay,
            $data['paye_tax'],
            $data['pension_deduction'],
            $data['loan_deduction'],
            $data['advance_deduction'],
            $data['other_deduction'],
            $total_deductions,
            $net_pay,
            $notes,
            $_SESSION['user_id']
        );
    }

    if ($stmt->execute()) {
        // Log the change
        $this->logPayrollChange(
            $conn,
            $employee_id,
            $payroll_id ? 'UPDATE' : 'INSERT',
            $change_reason,
            $_SESSION['user_id']
        );

        // Redirect with success message
        header("Location: process_payroll.php?period=$period&success=1&employee_id=$employee_id");
        exit;
    } else {
        // Error
        header("Location: edit_payroll.php?employee_id=$employee_id&period=$period&error=1");
        exit;
    }
}

// Log payroll changes
function logPayrollChange($conn, $employee_id, $action, $reason, $user_id)
{
    $stmt = $conn->prepare("
        INSERT INTO payroll_audit_log (
            employee_id, action_type, description, changed_by, ip_address, user_agent
        ) VALUES (?, ?, ?, ?, ?, ?)
    ");

    $ip = $_SERVER['REMOTE_ADDR'];
    $agent = $_SERVER['HTTP_USER_AGENT'];

    $stmt->bind_param("isssss", $employee_id, $action, $reason, $user_id, $ip, $agent);
    $stmt->execute();
}

// Redirect if accessed directly
header("Location: payroll.php");
exit;