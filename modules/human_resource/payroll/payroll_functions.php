<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

class PayrollProcessor
{
    private $conn;
    private $user_id;

    public function __construct($connection, $user_id)
    {
        $this->conn = $connection;
        $this->user_id = $user_id;
    }

    // Calculate gross pay
    public function calculateGrossPay($basic_salary, $allowances, $overtime, $bonus = 0, $commission = 0)
    {
        return $basic_salary + $allowances + $overtime + $bonus + $commission;
    }

    // Calculate PAYE tax (Malawi tax rates - simplified)
    public function calculatePAYE($gross_pay)
    {
        // Malawi tax brackets (2024 rates - simplified)
        if ($gross_pay <= 100000) {
            return 0;
        } elseif ($gross_pay <= 500000) {
            return ($gross_pay - 100000) * 0.25;
        } elseif ($gross_pay <= 1000000) {
            return (400000 * 0.25) + (($gross_pay - 500000) * 0.30);
        } else {
            return (400000 * 0.25) + (500000 * 0.30) + (($gross_pay - 1000000) * 0.35);
        }
    }

    // Calculate pension deduction
    public function calculatePension($gross_pay, $rate = 5)
    {
        $pension = $gross_pay * ($rate / 100);
        // Cap pension at MWK 50,000 per month
        return min($pension, 50000);
    }

    // Calculate net pay
    public function calculateNetPay($gross_pay, $tax, $pension, $loan = 0, $advance = 0, $other = 0)
    {
        $total_deductions = $tax + $pension + $loan + $advance + $other;
        return $gross_pay - $total_deductions;
    }

    // Generate payroll period
    public function generatePayrollPeriod($month, $year, $period_start, $period_end, $pay_date, $period_code)
    {
        $period_name = date('F Y', mktime(0, 0, 0, $month, 1, $year));

        // Check if period already exists
        $check_stmt = $this->conn->prepare("SELECT id FROM payroll_periods WHERE period_code = ?");
        $check_stmt->bind_param("s", $period_code);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();

        if ($check_result->num_rows > 0) {
            return $period_code; // Already exists
        }

        $stmt = $this->conn->prepare("INSERT INTO payroll_periods (period_code, period_name, start_date, end_date, pay_date, status, created_by) 
                                      VALUES (?, ?, ?, ?, ?, 'Open', ?)");
        $stmt->bind_param("sssssi", $period_code, $period_name, $period_start, $period_end, $pay_date, $this->user_id);

        if ($stmt->execute()) {
            return $period_code;
        } else {
            return false;
        }
    }

    // Process payroll for an employee
    public function processEmployeePayroll($employee_id, $payroll_period_id, $data)
    {
        // Get employee basic data
        $employee = $this->getEmployeeData($employee_id);

        if (!$employee) {
            return false;
        }

        // Calculate components
        $basic_salary = $employee['basic_salary'];

        // Use provided allowances or default to employee allowances
        $housing_allowance = $data['housing_allowance'] ?? $employee['housing_allowance'] ?? 0;
        $transport_allowance = $data['transport_allowance'] ?? $employee['transport_allowance'] ?? 0;
        $medical_allowance = $data['medical_allowance'] ?? $employee['medical_allowance'] ?? 0;
        $other_allowance = $data['other_allowance'] ?? $employee['other_allowance'] ?? 0;

        $allowances = $housing_allowance + $transport_allowance + $medical_allowance + $other_allowance;
        $overtime_amount = $data['overtime_amount'] ?? 0;
        $bonus_amount = $data['bonus_amount'] ?? 0;
        $commission_amount = $data['commission_amount'] ?? 0;

        $gross_pay = $this->calculateGrossPay($basic_salary, $allowances, $overtime_amount, $bonus_amount, $commission_amount);

        // Calculate deductions
        $paye_tax = $data['paye_tax'] ?? $this->calculatePAYE($gross_pay);
        $pension_deduction = $data['pension_deduction'] ?? $this->calculatePension($gross_pay);
        $loan_deduction = $data['loan_deduction'] ?? 0;
        $advance_deduction = $data['advance_deduction'] ?? 0;
        $other_deduction = $data['other_deduction'] ?? 0;

        $total_deductions = $paye_tax + $pension_deduction + $loan_deduction + $advance_deduction + $other_deduction;
        $net_pay = $this->calculateNetPay($gross_pay, $paye_tax, $pension_deduction, $loan_deduction, $advance_deduction, $other_deduction);

        // Generate unique payroll record ID
        $payroll_record_id = $payroll_period_id . '-' . str_pad($employee_id, 4, '0', STR_PAD_LEFT);

        // Check if record already exists
        $check_stmt = $this->conn->prepare("SELECT id FROM payroll_records WHERE payroll_period_id = ?");
        $check_stmt->bind_param("s", $payroll_record_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();

        if ($check_result->num_rows > 0) {
            // Update existing record
            $stmt = $this->conn->prepare("
                UPDATE payroll_records SET
                    basic_salary = ?,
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
                    notes = CONCAT(COALESCE(notes, ''), ' | ', ?),
                    updated_at = CURRENT_TIMESTAMP
                WHERE payroll_period_id = ?
            ");

            $notes = $data['notes'] ?? '';
            $stmt->bind_param(
                "ddddddddddddddddddss",
                $basic_salary,
                $housing_allowance,
                $transport_allowance,
                $medical_allowance,
                $other_allowance,
                $data['overtime_hours'] ?? 0,
                $data['overtime_rate'] ?? ($basic_salary / 160 * 1.5),
                $overtime_amount,
                $bonus_amount,
                $commission_amount,
                $gross_pay,
                $paye_tax,
                $pension_deduction,
                $loan_deduction,
                $advance_deduction,
                $other_deduction,
                $total_deductions,
                $net_pay,
                $notes,
                $payroll_record_id
            );
        } else {
            // Insert new record
            $stmt = $this->conn->prepare("INSERT INTO payroll_records 
                (payroll_period_id, employee_id, payroll_month, payroll_year, pay_period_start, pay_period_end, pay_date,
                 basic_salary, housing_allowance, transport_allowance, medical_allowance, other_allowance,
                 overtime_hours, overtime_rate, overtime_amount, bonus_amount, commission_amount,
                 gross_pay, paye_tax, pension_deduction, loan_deduction, advance_deduction, other_deduction,
                 total_deductions, net_pay, payment_method, bank_name, account_number,
                 payment_status, notes, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Draft', ?, ?)");

            // Extract month and year from period
            $parts = explode('-', $payroll_period_id);
            $payroll_month = (int) $parts[2];
            $payroll_year = (int) $parts[1];

            $pay_period_start = date('Y-m-01', mktime(0, 0, 0, $payroll_month, 1, $payroll_year));
            $pay_period_end = date('Y-m-t', mktime(0, 0, 0, $payroll_month, 1, $payroll_year));
            $pay_date = date('Y-m-05', mktime(0, 0, 0, $payroll_month + 1, 5, $payroll_year));

            // Default values for overtime
            $overtime_hours = $data['overtime_hours'] ?? 0;
            $overtime_rate = $data['overtime_rate'] ?? ($basic_salary / 160 * 1.5); // 1.5x hourly rate

            $stmt->bind_param(
                "siiisssdddddddddddddddddsdsssi",
                $payroll_record_id,
                $employee_id,
                $payroll_month,
                $payroll_year,
                $pay_period_start,
                $pay_period_end,
                $pay_date,
                $basic_salary,
                $housing_allowance,
                $transport_allowance,
                $medical_allowance,
                $other_allowance,
                $overtime_hours,
                $overtime_rate,
                $overtime_amount,
                $bonus_amount,
                $commission_amount,
                $gross_pay,
                $paye_tax,
                $pension_deduction,
                $loan_deduction,
                $advance_deduction,
                $other_deduction,
                $total_deductions,
                $net_pay,
                $employee['payment_method'] ?? 'Bank Transfer',
                $employee['bank_name'] ?? '',
                $employee['bank_account_number'] ?? '',
                $data['notes'] ?? '',
                $this->user_id
            );
        }

        return $stmt->execute();
    }

    // Get employee data
    private function getEmployeeData($employee_id)
    {
        $stmt = $this->conn->prepare("
            SELECT e.*, 
                   (e.housing_allowance + e.transport_allowance + e.medical_allowance + e.other_allowance) as total_allowances
            FROM employees e 
            WHERE e.id = ? AND e.employment_status = 'Active'
        ");
        $stmt->bind_param("i", $employee_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            return $result->fetch_assoc();
        }

        return false;
    }

    // Get all active employees
    public function getActiveEmployees($department_id = null)
    {
        $sql = "SELECT id, employee_code, first_name, last_name, department_id, position_title, 
                       basic_salary, salary_currency, employment_status 
                FROM employees 
                WHERE employment_status = 'Active'";

        if ($department_id) {
            $sql .= " AND department_id = ?";
        }

        $sql .= " ORDER BY first_name, last_name";

        $stmt = $this->conn->prepare($sql);

        if ($department_id) {
            $stmt->bind_param("i", $department_id);
        }

        $stmt->execute();
        return $stmt->get_result();
    }

    // Update payroll status
    public function updatePayrollStatus($payroll_period_id, $status)
    {
        $stmt = $this->conn->prepare("UPDATE payroll_periods SET status = ? WHERE period_code = ?");
        $stmt->bind_param("ss", $status, $payroll_period_id);
        return $stmt->execute();
    }

    // Get payroll summary
    public function getPayrollSummary($payroll_period_id)
    {
        $stmt = $this->conn->prepare("
            SELECT 
                COUNT(*) as employee_count,
                SUM(basic_salary) as total_basic,
                SUM(housing_allowance + transport_allowance + medical_allowance + other_allowance) as total_allowances,
                SUM(overtime_amount) as total_overtime,
                SUM(bonus_amount + commission_amount) as total_bonus_commission,
                SUM(gross_pay) as total_gross,
                SUM(paye_tax) as total_tax,
                SUM(pension_deduction) as total_pension,
                SUM(loan_deduction + advance_deduction + other_deduction) as total_other_deductions,
                SUM(total_deductions) as total_deductions,
                SUM(net_pay) as total_net
            FROM payroll_records 
            WHERE payroll_period_id LIKE ?
        ");

        $search_pattern = $payroll_period_id . '%';
        $stmt->bind_param("s", $search_pattern);
        $stmt->execute();
        $result = $stmt->get_result();

        return $result->fetch_assoc();
    }

    // Generate payroll for all employees without one
    public function generateAllPayroll($period_code)
    {
        $count = 0;

        // Get active employees without payroll for this period
        $stmt = $this->conn->prepare("
            SELECT e.* FROM employees e
            WHERE e.employment_status = 'Active'
            AND NOT EXISTS (
                SELECT 1 FROM payroll_records pr 
                WHERE pr.employee_id = e.id 
                AND pr.payroll_period_id LIKE ?
            )
        ");

        $search_pattern = $period_code . '%';
        $stmt->bind_param("s", $search_pattern);
        $stmt->execute();
        $result = $stmt->get_result();

        while ($employee = $result->fetch_assoc()) {
            // Generate payroll record with default values
            $data = [
                'housing_allowance' => $employee['housing_allowance'] ?? 0,
                'transport_allowance' => $employee['transport_allowance'] ?? 0,
                'medical_allowance' => $employee['medical_allowance'] ?? 0,
                'other_allowance' => $employee['other_allowance'] ?? 0,
                'overtime_amount' => 0,
                'bonus_amount' => 0,
                'commission_amount' => 0,
                'loan_deduction' => 0,
                'advance_deduction' => 0,
                'other_deduction' => 0,
                'notes' => 'Auto-generated payroll record'
            ];

            if ($this->processEmployeePayroll($employee['id'], $period_code, $data)) {
                $count++;
            }
        }

        return $count;
    }

    // Apply bonus to all employees
    public function applyBonusToAll($period_code, $amount)
    {
        $stmt = $this->conn->prepare("
            UPDATE payroll_records 
            SET bonus_amount = ?,
                gross_pay = gross_pay + ?,
                total_deductions = paye_tax + pension_deduction + loan_deduction + advance_deduction + other_deduction,
                net_pay = (gross_pay + ?) - total_deductions,
                updated_at = CURRENT_TIMESTAMP
            WHERE payroll_period_id LIKE ?
        ");

        $search_pattern = $period_code . '%';
        $stmt->bind_param("ddds", $amount, $amount, $amount, $search_pattern);
        return $stmt->execute();
    }

    // Update tax settings and recalculate
    public function updateTaxSettings($period_code, $tax_rate, $pension_rate)
    {
        // First get all records for this period
        $stmt = $this->conn->prepare("
            SELECT pr.* FROM payroll_records pr
            WHERE pr.payroll_period_id LIKE ?
        ");

        $search_pattern = $period_code . '%';
        $stmt->bind_param("s", $search_pattern);
        $stmt->execute();
        $result = $stmt->get_result();

        $updated = 0;

        while ($record = $result->fetch_assoc()) {
            // Recalculate tax based on current gross pay
            $gross_pay = $record['gross_pay'];
            $new_tax = $this->calculatePAYE($gross_pay);

            // Recalculate pension
            $new_pension = $this->calculatePension($gross_pay, $pension_rate);

            // Recalculate total deductions and net pay
            $total_deductions = $new_tax + $new_pension + $record['loan_deduction'] +
                $record['advance_deduction'] + $record['other_deduction'];
            $net_pay = $gross_pay - $total_deductions;

            // Update record
            $update_stmt = $this->conn->prepare("
                UPDATE payroll_records 
                SET paye_tax = ?,
                    pension_deduction = ?,
                    total_deductions = ?,
                    net_pay = ?,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = ?
            ");

            $update_stmt->bind_param("ddddi", $new_tax, $new_pension, $total_deductions, $net_pay, $record['id']);
            if ($update_stmt->execute()) {
                $updated++;
            }
        }

        return $updated;
    }

    // Validate payroll data
    public function validatePayroll($period_code)
    {
        $errors = 0;
        $warnings = 0;
        $checks_passed = 0;

        // Check 1: All employees have payroll records
        $check1_stmt = $this->conn->prepare("
            SELECT COUNT(*) as missing FROM employees e
            WHERE e.employment_status = 'Active'
            AND NOT EXISTS (
                SELECT 1 FROM payroll_records pr 
                WHERE pr.employee_id = e.id 
                AND pr.payroll_period_id LIKE ?
            )
        ");

        $search_pattern = $period_code . '%';
        $check1_stmt->bind_param("s", $search_pattern);
        $check1_stmt->execute();
        $check1_result = $check1_stmt->get_result();
        $missing = $check1_result->fetch_assoc()['missing'];

        if ($missing > 0) {
            $warnings++;
        } else {
            $checks_passed++;
        }

        // Check 2: Negative net pay
        $check2_stmt = $this->conn->prepare("
            SELECT COUNT(*) as negative FROM payroll_records 
            WHERE payroll_period_id LIKE ? AND net_pay < 0
        ");

        $check2_stmt->bind_param("s", $search_pattern);
        $check2_stmt->execute();
        $check2_result = $check2_stmt->get_result();
        $negative = $check2_result->fetch_assoc()['negative'];

        if ($negative > 0) {
            $errors++;
        } else {
            $checks_passed++;
        }

        // Check 3: Tax calculation sanity
        $check3_stmt = $this->conn->prepare("
            SELECT COUNT(*) as tax_issues FROM payroll_records 
            WHERE payroll_period_id LIKE ? AND paye_tax > gross_pay
        ");

        $check3_stmt->bind_param("s", $search_pattern);
        $check3_stmt->execute();
        $check3_result = $check3_stmt->get_result();
        $tax_issues = $check3_result->fetch_assoc()['tax_issues'];

        if ($tax_issues > 0) {
            $errors++;
        } else {
            $checks_passed++;
        }

        // Check 4: Pension calculation sanity
        $check4_stmt = $this->conn->prepare("
            SELECT COUNT(*) as pension_issues FROM payroll_records 
            WHERE payroll_period_id LIKE ? AND pension_deduction > gross_pay * 0.2
        ");

        $check4_stmt->bind_param("s", $search_pattern);
        $check4_stmt->execute();
        $check4_result = $check4_stmt->get_result();
        $pension_issues = $check4_result->fetch_assoc()['pension_issues'];

        if ($pension_issues > 0) {
            $warnings++;
        } else {
            $checks_passed++;
        }

        return [
            'success' => true,
            'errors' => $errors,
            'warnings' => $warnings,
            'checks_passed' => $checks_passed,
            'missing_records' => $missing,
            'negative_net_pay' => $negative,
            'tax_issues' => $tax_issues,
            'pension_issues' => $pension_issues
        ];
    }

    // Prepare for approval
    public function prepareForApproval($period_code)
    {
        // First validate
        $validation = $this->validatePayroll($period_code);

        if ($validation['errors'] > 0) {
            return [
                'success' => false,
                'message' => 'Cannot proceed to approval. Please fix errors first.',
                'validation' => $validation
            ];
        }

        // Update payroll period status
        $stmt = $this->conn->prepare("
            UPDATE payroll_periods 
            SET status = 'Pending Approval'
            WHERE period_code = ?
        ");

        $stmt->bind_param("s", $period_code);
        $success = $stmt->execute();

        if ($success) {
            // Update all payroll records to Pending status
            $update_records_stmt = $this->conn->prepare("
                UPDATE payroll_records 
                SET payment_status = 'Pending'
                WHERE payroll_period_id LIKE ?
            ");

            $search_pattern = $period_code . '%';
            $update_records_stmt->bind_param("s", $search_pattern);
            $update_records_stmt->execute();
        }

        return [
            'success' => $success,
            'message' => $success ? 'Payroll ready for approval' : 'Error updating status',
            'validation' => $validation
        ];
    }

    // Delete payroll record
    public function deletePayrollRecord($payroll_id)
    {
        $stmt = $this->conn->prepare("DELETE FROM payroll_records WHERE id = ?");
        $stmt->bind_param("i", $payroll_id);
        return $stmt->execute();
    }

    // Save payroll as draft
    public function saveAsDraft($period_code)
    {
        $stmt = $this->conn->prepare("
            UPDATE payroll_periods 
            SET status = 'Open'
            WHERE period_code = ?
        ");

        $stmt->bind_param("s", $period_code);
        return $stmt->execute();
    }

    // Get employee payroll details
    public function getEmployeePayroll($employee_id, $period_code)
    {
        $stmt = $this->conn->prepare("
            SELECT pr.*, e.first_name, e.last_name, e.employee_code, 
                   d.department_name, e.basic_salary as employee_basic_salary
            FROM payroll_records pr
            JOIN employees e ON pr.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            WHERE pr.employee_id = ? 
            AND pr.payroll_period_id LIKE ?
            LIMIT 1
        ");

        $search_pattern = $period_code . '%';
        $stmt->bind_param("is", $employee_id, $search_pattern);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            return $result->fetch_assoc();
        }

        return null;
    }

    // Recalculate single employee payroll
    public function recalculateEmployee($employee_id, $period_code)
    {
        // Get existing payroll data
        $payroll_data = $this->getEmployeePayroll($employee_id, $period_code);

        if (!$payroll_data) {
            return false;
        }

        // Get employee data
        $employee = $this->getEmployeeData($employee_id);

        if (!$employee) {
            return false;
        }

        // Recalculate based on current data
        $gross_pay = $this->calculateGrossPay(
            $employee['basic_salary'],
            $payroll_data['housing_allowance'] + $payroll_data['transport_allowance'] +
            $payroll_data['medical_allowance'] + $payroll_data['other_allowance'],
            $payroll_data['overtime_amount'],
            $payroll_data['bonus_amount'],
            $payroll_data['commission_amount']
        );

        $paye_tax = $this->calculatePAYE($gross_pay);
        $pension_deduction = $this->calculatePension($gross_pay);

        $total_deductions = $paye_tax + $pension_deduction + $payroll_data['loan_deduction'] +
            $payroll_data['advance_deduction'] + $payroll_data['other_deduction'];
        $net_pay = $gross_pay - $total_deductions;

        // Update the record
        $stmt = $this->conn->prepare("
            UPDATE payroll_records 
            SET gross_pay = ?,
                paye_tax = ?,
                pension_deduction = ?,
                total_deductions = ?,
                net_pay = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");

        $stmt->bind_param("dddddi", $gross_pay, $paye_tax, $pension_deduction, $total_deductions, $net_pay, $payroll_data['id']);
        return $stmt->execute();
    }

    // Get payroll period details
    public function getPayrollPeriod($period_code)
    {
        $stmt = $this->conn->prepare("
            SELECT * FROM payroll_periods 
            WHERE period_code = ?
        ");

        $stmt->bind_param("s", $period_code);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            return $result->fetch_assoc();
        }

        return null;
    }

    // Get all payroll periods
    public function getAllPayrollPeriods($status = null)
    {
        $sql = "SELECT * FROM payroll_periods";

        if ($status) {
            $sql .= " WHERE status = ?";
        }

        $sql .= " ORDER BY start_date DESC";

        $stmt = $this->conn->prepare($sql);

        if ($status) {
            $stmt->bind_param("s", $status);
        }

        $stmt->execute();
        return $stmt->get_result();
    }
}

// Handle POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $payroll = new PayrollProcessor($conn, $_SESSION['user_id']);
    $response = ['success' => false, 'message' => 'Unknown action'];

    try {
        switch ($_POST['action']) {
            case 'generate_payroll':
                $period_code = $payroll->generatePayrollPeriod(
                    $_POST['month'],
                    $_POST['year'],
                    $_POST['period_start'] ?? date('Y-m-01'),
                    $_POST['period_end'] ?? date('Y-m-t'),
                    $_POST['pay_date'] ?? date('Y-m-05', strtotime('+1 month')),
                    $_POST['payroll_code'] ?? 'PR-' . $_POST['year'] . '-' . str_pad($_POST['month'], 2, '0', STR_PAD_LEFT)
                );
                $response = ['success' => (bool) $period_code, 'period_code' => $period_code];
                break;

            case 'get_employees':
                $department_id = $_POST['department_id'] ?? null;
                $result = $payroll->getActiveEmployees($department_id);
                $employees = [];
                while ($row = $result->fetch_assoc()) {
                    $employees[] = $row;
                }
                $response = ['success' => true, 'employees' => $employees];
                break;

            case 'calculate_payroll':
                $employee_id = $_POST['employee_id'];
                $period_id = $_POST['period_id'];
                $data = json_decode($_POST['data'], true);

                $success = $payroll->processEmployeePayroll($employee_id, $period_id, $data);
                $response = ['success' => $success];
                break;

            case 'get_summary':
                $summary = $payroll->getPayrollSummary($_POST['period_id']);
                $response = ['success' => true, 'summary' => $summary];
                break;

            case 'generate_all':
                $count = $payroll->generateAllPayroll($_POST['period']);
                $response = ['success' => $count > 0, 'count' => $count];
                break;

            case 'apply_bonus':
                $success = $payroll->applyBonusToAll($_POST['period'], $_POST['amount']);
                $response = ['success' => $success];
                break;

            case 'update_tax_settings':
                $updated = $payroll->updateTaxSettings($_POST['period'], $_POST['tax_rate'], $_POST['pension_rate']);
                $response = ['success' => $updated > 0, 'count' => $updated];
                break;

            case 'validate_payroll':
                $result = $payroll->validatePayroll($_POST['period']);
                $response = $result;
                break;

            case 'prepare_for_approval':
                $result = $payroll->prepareForApproval($_POST['period']);
                $response = $result;
                break;

            case 'delete_payroll':
                $success = $payroll->deletePayrollRecord($_POST['payroll_id']);
                $response = ['success' => $success];
                break;

            case 'save_draft':
                $success = $payroll->saveAsDraft($_POST['period']);
                $response = ['success' => $success];
                break;

            case 'recalculate_employee':
                $success = $payroll->recalculateEmployee($_POST['employee_id'], $_POST['period']);
                $response = ['success' => $success];
                break;

            case 'get_employee_payroll':
                $payroll_data = $payroll->getEmployeePayroll($_POST['employee_id'], $_POST['period']);
                $response = ['success' => !empty($payroll_data), 'data' => $payroll_data];
                break;

            case 'get_payroll_period':
                $period_data = $payroll->getPayrollPeriod($_POST['period_code']);
                $response = ['success' => !empty($period_data), 'data' => $period_data];
                break;

            default:
                $response = ['success' => false, 'message' => 'Invalid action'];
        }
    } catch (Exception $e) {
        $response = ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
    }

    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

// Handle GET requests for AJAX calls
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action'])) {
    $payroll = new PayrollProcessor($conn, $_SESSION['user_id']);
    $response = ['success' => false, 'message' => 'Unknown action'];

    try {
        switch ($_GET['action']) {
            case 'get_periods':
                $status = $_GET['status'] ?? null;
                $result = $payroll->getAllPayrollPeriods($status);
                $periods = [];
                while ($row = $result->fetch_assoc()) {
                    $periods[] = $row;
                }
                $response = ['success' => true, 'periods' => $periods];
                break;

            case 'get_payroll_details':
                $employee_id = $_GET['employee_id'];
                $period = $_GET['period'];
                $data = $payroll->getEmployeePayroll($employee_id, $period);
                $response = ['success' => !empty($data), 'data' => $data];
                break;

            case 'validate_period':
                $period_code = $_GET['period'];
                $validation = $payroll->validatePayroll($period_code);
                $response = $validation;
                break;

            default:
                $response = ['success' => false, 'message' => 'Invalid action'];
        }
    } catch (Exception $e) {
        $response = ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
    }

    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}
?>