<?php
// Start the session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if the user is not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

// Include database connection - FIXED PATH
require_once '../../../includes/db_connect.php';

// Initialize variables with default values to prevent undefined variable errors
$total_employees = 0;
$active_employees = 0;
$on_leave = 0;
$new_hires = 0;
$department_stats = [];
$employees = [];
$total_count = 0;
$total_pages = 1;
$departments = [];
$search = '';
$status_filter = 'all';
$sort_by = 'hire_date_desc';
$page = 1;

// Check if employees table exists, if not create it
try {
    $table_check = $conn->query("SHOW TABLES LIKE 'employees'");
    if ($table_check->num_rows == 0) {
        // Create employees table if it doesn't exist
        $create_table_sql = "
        CREATE TABLE IF NOT EXISTS employees (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_code VARCHAR(20) UNIQUE NOT NULL,
            first_name VARCHAR(100) NOT NULL,
            last_name VARCHAR(100) NOT NULL,
            middle_name VARCHAR(100),
            gender ENUM('Male', 'Female', 'Other'),
            date_of_birth DATE,
            national_id VARCHAR(50),
            passport_number VARCHAR(50),
            personal_email VARCHAR(255),
            work_email VARCHAR(255),
            personal_phone VARCHAR(20),
            work_phone VARCHAR(20),
            address TEXT,
            city VARCHAR(100),
            state_province VARCHAR(100),
            postal_code VARCHAR(20),
            country VARCHAR(100) DEFAULT 'Malawi',
            employment_type ENUM('Full-time', 'Part-time', 'Contract', 'Intern', 'Probation') DEFAULT 'Full-time',
            employment_status ENUM('Active', 'Inactive', 'On Leave', 'Terminated', 'Resigned') DEFAULT 'Active',
            hire_date DATE NOT NULL,
            termination_date DATE,
            probation_start_date DATE,
            probation_end_date DATE,
            department_id INT,
            position_title VARCHAR(100) NOT NULL,
            job_grade VARCHAR(20),
            reporting_to INT,
            work_location ENUM('Main Office', 'Branch Office', 'Remote', 'Hybrid') DEFAULT 'Main Office',
            work_schedule VARCHAR(50) DEFAULT '9-5',
            basic_salary DECIMAL(15,2) DEFAULT 0.00,
            salary_currency VARCHAR(3) DEFAULT 'MWK',
            pay_frequency ENUM('Monthly', 'Bi-weekly', 'Weekly', 'Daily') DEFAULT 'Monthly',
            bank_name VARCHAR(100),
            bank_account_number VARCHAR(50),
            bank_account_name VARCHAR(100),
            housing_allowance DECIMAL(15,2) DEFAULT 0.00,
            transport_allowance DECIMAL(15,2) DEFAULT 0.00,
            medical_allowance DECIMAL(15,2) DEFAULT 0.00,
            other_allowance DECIMAL(15,2) DEFAULT 0.00,
            benefits TEXT,
            tax_number VARCHAR(50),
            tax_status ENUM('Single', 'Married', 'Head of Household') DEFAULT 'Single',
            tax_exemptions INT DEFAULT 0,
            emergency_contact_name VARCHAR(200),
            emergency_contact_phone VARCHAR(20),
            emergency_contact_relationship VARCHAR(50),
            highest_education VARCHAR(100),
            institution VARCHAR(200),
            graduation_year YEAR,
            skills TEXT,
            certifications TEXT,
            profile_picture VARCHAR(255),
            created_by INT,
            updated_by INT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        ";

        if ($conn->query($create_table_sql) === TRUE) {
            // Also create departments table if it doesn't exist
            $conn->query("
                CREATE TABLE IF NOT EXISTS departments (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    department_code VARCHAR(20) UNIQUE NOT NULL,
                    department_name VARCHAR(100) NOT NULL,
                    description TEXT,
                    head_of_department INT DEFAULT NULL,
                    budget DECIMAL(15,2) DEFAULT 0.00,
                    status ENUM('Active', 'Inactive') DEFAULT 'Active',
                    created_by INT DEFAULT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
            ");

            // Insert sample departments
            $conn->query("
                INSERT INTO departments (department_code, department_name, description) VALUES
                ('DEPT-001', 'Human Resources', 'HR Department'),
                ('DEPT-002', 'Finance', 'Accounting and Finance Department'),
                ('DEPT-003', 'Information Technology', 'IT Support and Development'),
                ('DEPT-004', 'Sales', 'Sales and Business Development'),
                ('DEPT-005', 'Marketing', 'Marketing and Advertising'),
                ('DEPT-006', 'Operations', 'Business Operations'),
                ('DEPT-007', 'Customer Service', 'Customer Support and Service'),
                ('DEPT-008', 'Production', 'Manufacturing and Production')
                ON DUPLICATE KEY UPDATE department_name=VALUES(department_name);
            ");

            // Insert sample employees
            $conn->query("
                INSERT INTO employees (
                    employee_code, first_name, last_name, gender, date_of_birth,
                    work_email, personal_phone, address, city, country,
                    employment_type, employment_status, hire_date,
                    department_id, position_title, work_location,
                    basic_salary, salary_currency, pay_frequency,
                    tax_number, tax_status, emergency_contact_name, emergency_contact_phone,
                    housing_allowance, transport_allowance, medical_allowance, other_allowance,
                    created_by
                ) VALUES
                ('EMP-001', 'John', 'Doe', 'Male', '1990-05-15',
                 'john.doe@company.com', '+265 888 123456', '123 Main St', 'Lilongwe', 'Malawi',
                 'Full-time', 'Active', '2023-01-15',
                 2, 'Finance Manager', 'Main Office',
                 1500000.00, 'MWK', 'Monthly',
                 'TIN001', 'Single', 'Jane Doe', '+265 999 123456',
                 200000.00, 150000.00, 50000.00, 0.00,
                 1),
                
                ('EMP-002', 'Sarah', 'Smith', 'Female', '1992-08-22',
                 'sarah.smith@company.com', '+265 887 654321', '456 Market St', 'Blantyre', 'Malawi',
                 'Full-time', 'Active', '2023-02-01',
                 1, 'HR Manager', 'Main Office',
                 1200000.00, 'MWK', 'Monthly',
                 'TIN002', 'Married', 'Mike Smith', '+265 999 654321',
                 180000.00, 120000.00, 45000.00, 0.00,
                 1)
                ON DUPLICATE KEY UPDATE first_name=VALUES(first_name), last_name=VALUES(last_name);
            ");

            // Add indexes
            $conn->query("ALTER TABLE employees ADD INDEX idx_employee_code (employee_code)");
            $conn->query("ALTER TABLE employees ADD INDEX idx_status (employment_status)");
        }
    }
} catch (Exception $e) {
    error_log("Table creation error: " . $e->getMessage());
}

// Get employee statistics
try {
    $total_stmt = $conn->prepare("SELECT COUNT(*) as total FROM employees");
    if ($total_stmt) {
        $total_stmt->execute();
        $total_result = $total_stmt->get_result();
        if ($total_result) {
            $total_data = $total_result->fetch_assoc();
            $total_employees = $total_data['total'] ?? 0;
        }
    }

    $active_stmt = $conn->prepare("SELECT COUNT(*) as total FROM employees WHERE employment_status = 'Active'");
    if ($active_stmt) {
        $active_stmt->execute();
        $active_result = $active_stmt->get_result();
        if ($active_result) {
            $active_data = $active_result->fetch_assoc();
            $active_employees = $active_data['total'] ?? 0;
        }
    }

    $leave_stmt = $conn->prepare("SELECT COUNT(*) as total FROM employees WHERE employment_status = 'On Leave'");
    if ($leave_stmt) {
        $leave_stmt->execute();
        $leave_result = $leave_stmt->get_result();
        if ($leave_result) {
            $leave_data = $leave_result->fetch_assoc();
            $on_leave = $leave_data['total'] ?? 0;
        }
    }

    $new_stmt = $conn->prepare("SELECT COUNT(*) as total FROM employees WHERE hire_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)");
    if ($new_stmt) {
        $new_stmt->execute();
        $new_result = $new_stmt->get_result();
        if ($new_result) {
            $new_data = $new_result->fetch_assoc();
            $new_hires = $new_data['total'] ?? 0;
        }
    }

    // Get department distribution
    $dept_stmt = $conn->prepare("
        SELECT d.department_name, COUNT(e.id) as employee_count
        FROM departments d
        LEFT JOIN employees e ON d.id = e.department_id
        GROUP BY d.id
        ORDER BY employee_count DESC
        LIMIT 5
    ");
    if ($dept_stmt) {
        $dept_stmt->execute();
        $dept_result = $dept_stmt->get_result();
        if ($dept_result) {
            $department_stats = [];
            while ($row = $dept_result->fetch_assoc()) {
                $department_stats[] = $row;
            }
        }
    }

} catch (Exception $e) {
    error_log("Statistics error: " . $e->getMessage());
    // Variables already initialized with default values
}

// Get GET parameters with defaults
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';
$sort_by = isset($_GET['sort']) ? $_GET['sort'] : 'hire_date_desc';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 12;
$offset = ($page - 1) * $limit;

// Build query for employees
try {
    $query = "
        SELECT e.*, d.department_name 
        FROM employees e
        LEFT JOIN departments d ON e.department_id = d.id
        WHERE 1=1
    ";

    $params = [];
    $types = '';

    if (!empty($search)) {
        $query .= " AND (
            e.first_name LIKE ? OR 
            e.last_name LIKE ? OR 
            e.employee_code LIKE ? OR 
            e.work_email LIKE ? OR 
            e.position_title LIKE ?
        )";
        $search_param = "%$search%";
        $params = array_fill(0, 5, $search_param);
        $types = str_repeat('s', 5);
    }

    if ($status_filter !== 'all') {
        $query .= " AND e.employment_status = ?";
        $params[] = $status_filter;
        $types .= 's';
    }

    // Add sorting
    switch ($sort_by) {
        case 'name_asc':
            $query .= " ORDER BY e.first_name ASC, e.last_name ASC";
            break;
        case 'name_desc':
            $query .= " ORDER BY e.first_name DESC, e.last_name DESC";
            break;
        case 'salary_desc':
            $query .= " ORDER BY e.basic_salary DESC";
            break;
        case 'salary_asc':
            $query .= " ORDER BY e.basic_salary ASC";
            break;
        case 'hire_date_desc':
        default:
            $query .= " ORDER BY e.hire_date DESC";
            break;
    }

    // Add pagination
    $query .= " LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $offset;
    $types .= 'ii';

    // Execute query
    if (!empty($params)) {
        $stmt = $conn->prepare($query);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result) {
                $employees = [];
                while ($row = $result->fetch_assoc()) {
                    $employees[] = $row;
                }
            }
        }
    } else {
        $result = $conn->query($query);
        if ($result) {
            $employees = [];
            while ($row = $result->fetch_assoc()) {
                $employees[] = $row;
            }
        }
    }

    // Get total count for pagination
    $count_query = "SELECT COUNT(*) as total FROM employees e WHERE 1=1";
    if (!empty($search)) {
        $count_query .= " AND (
            e.first_name LIKE '%" . $conn->real_escape_string($search) . "%' OR 
            e.last_name LIKE '%" . $conn->real_escape_string($search) . "%' OR 
            e.employee_code LIKE '%" . $conn->real_escape_string($search) . "%' OR 
            e.work_email LIKE '%" . $conn->real_escape_string($search) . "%' OR 
            e.position_title LIKE '%" . $conn->real_escape_string($search) . "%'
        )";
    }
    if ($status_filter !== 'all') {
        $count_query .= " AND e.employment_status = '" . $conn->real_escape_string($status_filter) . "'";
    }

    $count_result = $conn->query($count_query);
    if ($count_result) {
        $count_data = $count_result->fetch_assoc();
        $total_count = $count_data['total'] ?? 0;
        $total_pages = ceil($total_count / $limit);
    }

} catch (Exception $e) {
    error_log("Employees query error: " . $e->getMessage());
    $employees = [];
    $total_count = 0;
    $total_pages = 1;
}

// Get all departments for filter
try {
    $depts_stmt = $conn->prepare("SELECT id, department_name FROM departments ORDER BY department_name");
    if ($depts_stmt) {
        $depts_stmt->execute();
        $depts_result = $depts_stmt->get_result();
        if ($depts_result) {
            $departments = [];
            while ($row = $depts_result->fetch_assoc()) {
                $departments[] = $row;
            }
        }
    }
} catch (Exception $e) {
    error_log("Departments query error: " . $e->getMessage());
    $departments = [];
}

$page_title = "Employees - AccuFlow";
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $page_title ?></title>

    <!-- Tailwind CSS -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f4ff 0%, #e8edff 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        /* HR-themed background pattern - MORE VISIBLE */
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

        /* Floating HR/Icons - MORE VISIBLE */
        .floating-icons {
            position: fixed;
            width: 100%;
            height: 100%;
            pointer-events: none;
            z-index: -1;
        }

        .floating-icon {
            position: absolute;
            opacity: 0.15;
            color: #667eea;
            font-size: 2.5rem;
            animation: float 25s infinite linear;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.1));
        }

        .floating-icon:nth-child(1) {
            top: 5%;
            left: 8%;
            animation-delay: 0s;
            color: #667eea;
            font-size: 3rem;
        }

        .floating-icon:nth-child(2) {
            top: 15%;
            right: 12%;
            animation-delay: -3s;
            color: #764ba2;
            font-size: 2.8rem;
        }

        .floating-icon:nth-child(3) {
            bottom: 25%;
            left: 10%;
            animation-delay: -5s;
            color: #10b981;
            font-size: 3.2rem;
        }

        .floating-icon:nth-child(4) {
            top: 35%;
            right: 15%;
            animation-delay: -7s;
            color: #f59e0b;
            font-size: 2.6rem;
        }

        .floating-icon:nth-child(5) {
            bottom: 15%;
            right: 8%;
            animation-delay: -9s;
            color: #ef4444;
            font-size: 3rem;
        }

        .floating-icon:nth-child(6) {
            top: 55%;
            left: 15%;
            animation-delay: -11s;
            color: #3b82f6;
            font-size: 2.7rem;
        }

        .floating-icon:nth-child(7) {
            bottom: 8%;
            right: 20%;
            animation-delay: -13s;
            color: #8b5cf6;
            font-size: 3.1rem;
        }

        .floating-icon:nth-child(8) {
            top: 10%;
            right: 25%;
            animation-delay: -15s;
            color: #06b6d4;
            font-size: 2.9rem;
        }

        .floating-icon:nth-child(9) {
            top: 70%;
            left: 5%;
            animation-delay: -17s;
            color: #ec4899;
            font-size: 3rem;
        }

        .floating-icon:nth-child(10) {
            bottom: 40%;
            right: 5%;
            animation-delay: -19s;
            color: #14b8a6;
            font-size: 2.8rem;
        }

        .floating-icon:nth-child(11) {
            top: 45%;
            left: 25%;
            animation-delay: -21s;
            color: #f97316;
            font-size: 3.2rem;
        }

        .floating-icon:nth-child(12) {
            bottom: 30%;
            left: 30%;
            animation-delay: -23s;
            color: #8b5cf6;
            font-size: 2.6rem;
        }

        .floating-icon:nth-child(13) {
            top: 25%;
            left: 70%;
            animation-delay: -25s;
            color: #3b82f6;
            font-size: 3rem;
        }

        .floating-icon:nth-child(14) {
            bottom: 60%;
            right: 30%;
            animation-delay: -27s;
            color: #10b981;
            font-size: 2.9rem;
        }

        .floating-icon:nth-child(15) {
            top: 80%;
            right: 10%;
            animation-delay: -29s;
            color: #ef4444;
            font-size: 3.1rem;
        }

        .floating-icon:nth-child(16) {
            bottom: 10%;
            left: 20%;
            animation-delay: -31s;
            color: #f59e0b;
            font-size: 2.7rem;
        }

        /* HR-themed SVG patterns - MORE VISIBLE */
        .hr-pattern {
            position: fixed;
            opacity: 0.12;
            z-index: -1;
            filter: drop-shadow(0 8px 16px rgba(0, 0, 0, 0.1));
        }

        .pattern-1 {
            top: 50px;
            right: 50px;
            width: 450px;
            height: 450px;
            background-image: url("data:image/svg+xml,%3Csvg width='250' height='250' viewBox='0 0 250 250' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M125 65 Q190 65 190 125 T125 185 Q60 185 60 125 T125 65' fill='none' stroke='%23667eea' stroke-width='3'/%3E%3Ccircle cx='125' cy='125' r='40' fill='none' stroke='%2310b981' stroke-width='3'/%3E%3Cpath d='M125 90 L165 125 L125 160 L85 125 Z' fill='none' stroke='%23f59e0b' stroke-width='3'/%3E%3C/svg%3E");
            background-size: contain;
            background-repeat: no-repeat;
            transform: rotate(20deg);
        }

        .pattern-2 {
            bottom: 50px;
            left: 50px;
            width: 350px;
            height: 350px;
            background-image: url("data:image/svg+xml,%3Csvg width='200' height='200' viewBox='0 0 200 200' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M40 40 H160 V160 H40 Z' fill='none' stroke='%233b82f6' stroke-width='3'/%3E%3Cline x1='40' y1='100' x2='160' y2='100' stroke='%238b5cf6' stroke-width='3' stroke-dasharray='8,8'/%3E%3Cline x1='100' y1='40' x2='100' y2='160' stroke='%23ef4444' stroke-width='3' stroke-dasharray='8,8'/%3E%3Ccircle cx='100' cy='100' r='25' fill='none' stroke='%2306b6d4' stroke-width='3'/%3E%3C/svg%3E");
            background-size: contain;
            background-repeat: no-repeat;
            transform: rotate(-15deg);
        }

        .pattern-3 {
            top: 150px;
            left: 100px;
            width: 300px;
            height: 300px;
            background-image: url("data:image/svg+xml,%3Csvg width='180' height='180' viewBox='0 0 180 180' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M90 30 Q150 30 150 90 T90 150 Q30 150 30 90 T90 30' fill='none' stroke='%23ec4899' stroke-width='3'/%3E%3Cpolygon points='90,50 130,90 90,130 50,90' fill='none' stroke='%2314b8a6' stroke-width='3'/%3E%3C/svg%3E");
            background-size: contain;
            background-repeat: no-repeat;
            transform: rotate(10deg);
            opacity: 0.1;
        }

        /* Subtle grid lines - MORE VISIBLE */
        .grid-lines {
            position: fixed;
            width: 100%;
            height: 100%;
            background-image:
                linear-gradient(to right, rgba(102, 126, 234, 0.08) 1.5px, transparent 1.5px),
                linear-gradient(to bottom, rgba(102, 126, 234, 0.08) 1.5px, transparent 1.5px);
            background-size: 60px 60px;
            z-index: -1;
        }

        /* Floating dots pattern - MORE VISIBLE */
        .dots-pattern {
            position: fixed;
            width: 100%;
            height: 100%;
            background-image:
                radial-gradient(rgba(102, 126, 234, 0.15) 2px, transparent 2px),
                radial-gradient(rgba(59, 130, 246, 0.1) 1.5px, transparent 1.5px);
            background-size: 40px 40px, 25px 25px;
            background-position: 0 0, 20px 20px;
            z-index: -1;
        }

        /* Geometric shapes - MORE VISIBLE */
        .geometric-shape {
            position: fixed;
            border-radius: 25px;
            opacity: 0.1;
            z-index: -1;
            filter: blur(1px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
        }

        .shape-1 {
            width: 250px;
            height: 250px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            top: 5%;
            right: 10%;
            transform: rotate(45deg);
            animation: pulse 8s infinite alternate;
        }

        .shape-2 {
            width: 200px;
            height: 200px;
            background: linear-gradient(135deg, #10b981, #3b82f6);
            bottom: 15%;
            left: 8%;
            transform: rotate(30deg);
            border-radius: 40% 60% 60% 40% / 60% 30% 70% 40%;
            animation: pulse 10s infinite alternate-reverse;
        }

        .shape-3 {
            width: 180px;
            height: 180px;
            background: linear-gradient(135deg, #f59e0b, #ec4899);
            top: 65%;
            right: 20%;
            transform: rotate(60deg);
            border-radius: 50%;
            animation: pulse 12s infinite alternate;
            opacity: 0.08;
        }

        @keyframes float {
            0% {
                transform: translateY(0px) rotate(0deg) scale(1);
            }

            25% {
                transform: translateY(-25px) rotate(90deg) scale(1.05);
            }

            50% {
                transform: translateY(0px) rotate(180deg) scale(1);
            }

            75% {
                transform: translateY(25px) rotate(270deg) scale(1.05);
            }

            100% {
                transform: translateY(0px) rotate(360deg) scale(1);
            }
        }

        @keyframes pulse {
            0% {
                opacity: 0.08;
                transform: scale(1) rotate(var(--rotation, 45deg));
            }

            50% {
                opacity: 0.12;
                transform: scale(1.05) rotate(var(--rotation, 45deg));
            }

            100% {
                opacity: 0.08;
                transform: scale(1) rotate(var(--rotation, 45deg));
            }
        }

        /* Container styling */
        .container {
            position: relative;
            z-index: 1;
        }

        /* Employee table styles */
        .employee-table {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            transition: all 0.3s ease;
            border-left: 6px solid transparent;
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        .employee-table::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.1), transparent);
            border-radius: 0 20px 0 0;
        }

        .table-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 18px 24px;
            display: grid;
            grid-template-columns: 2fr 1.5fr 1.5fr 1fr 1fr 1fr auto;
            gap: 15px;
            font-weight: 600;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .table-row {
            padding: 18px 24px;
            display: grid;
            grid-template-columns: 2fr 1.5fr 1.5fr 1fr 1fr 1fr auto;
            gap: 15px;
            align-items: center;
            border-bottom: 1px solid #f1f5f9;
            transition: all 0.3s ease;
        }

        .table-row:hover {
            background: linear-gradient(90deg, rgba(102, 126, 234, 0.05) 0%, rgba(118, 75, 162, 0.03) 100%);
            transform: translateY(-1px);
            box-shadow: 0 3px 15px rgba(0, 0, 0, 0.05);
        }

        .table-row:last-child {
            border-bottom: none;
        }

        .employee-avatar {
            width: 45px;
            height: 45px;
            border-radius: 12px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            color: white;
            font-weight: 600;
            position: relative;
            overflow: hidden;
            box-shadow: 0 4px 10px rgba(102, 126, 234, 0.3);
        }

        .employee-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .employee-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .employee-details h4 {
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 2px;
        }

        .employee-details p {
            font-size: 13px;
            color: #64748b;
        }

        .employee-id {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            display: inline-block;
            margin-top: 3px;
        }

        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            letter-spacing: 0.3px;
            text-transform: uppercase;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .status-badge:before {
            content: '';
            width: 8px;
            height: 8px;
            border-radius: 50%;
            display: inline-block;
        }

        .status-active {
            background: rgba(16, 185, 129, 0.1);
            color: #059669;
        }

        .status-active:before {
            background: #10b981;
        }

        .status-inactive {
            background: rgba(239, 68, 68, 0.1);
            color: #dc2626;
        }

        .status-inactive:before {
            background: #ef4444;
        }

        .status-leave {
            background: rgba(245, 158, 11, 0.1);
            color: #d97706;
        }

        .status-leave:before {
            background: #f59e0b;
        }

        .department-badge {
            background: #f1f5f9;
            color: #475569;
            padding: 5px 12px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 500;
            display: inline-block;
            border: 1px solid #e2e8f0;
        }

        .salary-display {
            font-family: 'Courier New', monospace;
            background: linear-gradient(135deg, #f3f4f6 0%, #e5e7eb 100%);
            padding: 6px 12px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 600;
            color: #1e293b;
            border: 1px solid #e5e7eb;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
        }

        .action-btn {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s ease;
            cursor: pointer;
            font-size: 14px;
        }

        .action-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }

        .view-btn {
            background: rgba(59, 130, 246, 0.1);
            color: #3b82f6;
        }

        .view-btn:hover {
            background: #3b82f6;
            color: white;
        }

        .edit-btn {
            background: rgba(16, 185, 129, 0.1);
            color: #10b981;
        }

        .edit-btn:hover {
            background: #10b981;
            color: white;
        }

        .more-btn {
            background: rgba(99, 102, 241, 0.1);
            color: #6366f1;
        }

        .more-btn:hover {
            background: #6366f1;
            color: white;
        }

        .stats-card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 12px;
            padding: 15px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        .stats-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.15);
        }

        .stats-card:before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
        }

        .stats-total:before {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }

        .stats-active:before {
            background: linear-gradient(135deg, #10b981 0%, #34d399 100%);
        }

        .stats-leave:before {
            background: linear-gradient(135deg, #f59e0b 0%, #fbbf24 100%);
        }

        .stats-new:before {
            background: linear-gradient(135deg, #8b5cf6 0%, #a78bfa 100%);
        }

        .filter-btn {
            padding: 8px 16px;
            border-radius: 10px;
            font-size: 14px;
            transition: all 0.3s ease;
            border: 2px solid transparent;
            font-weight: 500;
            background: rgba(255, 255, 255, 0.95);
            color: #64748b;
            backdrop-filter: blur(5px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        }

        .filter-btn.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-color: #667eea;
            box-shadow: 0 6px 20px rgba(102, 126, 234, 0.4);
        }

        .filter-btn:not(.active):hover {
            border-color: #667eea;
            color: #667eea;
            transform: translateY(-1px);
            box-shadow: 0 6px 15px rgba(102, 126, 234, 0.2);
        }

        .search-box {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 12px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
            border: 2px solid transparent;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        .search-box:focus-within {
            box-shadow: 0 12px 30px rgba(102, 126, 234, 0.2);
            border-color: #667eea;
        }

        .empty-state {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
            padding: 50px 30px;
            text-align: center;
            box-shadow: 0 15px 35px rgba(102, 126, 234, 0.3);
        }

        .pagination-btn {
            padding: 8px 14px;
            border-radius: 10px;
            transition: all 0.3s ease;
            border: 2px solid #e2e8f0;
            background: rgba(255, 255, 255, 0.95);
            color: #475569;
            font-weight: 500;
            backdrop-filter: blur(5px);
        }

        .pagination-btn.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-color: #667eea;
            box-shadow: 0 6px 20px rgba(102, 126, 234, 0.4);
        }

        .pagination-btn:hover:not(.active) {
            border-color: #667eea;
            color: #667eea;
            transform: translateY(-1px);
            box-shadow: 0 6px 15px rgba(102, 126, 234, 0.2);
        }

        .quick-action-btn {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 12px;
            padding: 15px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
            border: 2px solid transparent;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        .quick-action-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.15);
            border-color: #667eea;
        }

        /* Decorative elements */
        .decorative-line {
            position: fixed;
            height: 2px;
            background: linear-gradient(90deg, transparent, #667eea, transparent);
            z-index: -1;
            opacity: 0.1;
        }

        .line-1 {
            top: 30%;
            left: 10%;
            right: 10%;
            width: 80%;
        }

        .line-2 {
            bottom: 40%;
            left: 5%;
            right: 5%;
            width: 90%;
            background: linear-gradient(90deg, transparent, #10b981, transparent);
        }

        @media (max-width: 1024px) {

            .table-header,
            .table-row {
                grid-template-columns: 2fr 1.5fr 1fr 1fr auto;
            }

            .table-header .column:nth-child(4),
            .table-row .column:nth-child(4) {
                display: none;
            }
        }

        @media (max-width: 768px) {

            .table-header,
            .table-row {
                grid-template-columns: 2fr 1.5fr auto;
            }

            .table-header .column:nth-child(3),
            .table-header .column:nth-child(5),
            .table-row .column:nth-child(3),
            .table-row .column:nth-child(5) {
                display: none;
            }
        }
    </style>
</head>

<body class="py-6">

    <!-- Background Elements - ENHANCED VISIBILITY -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-users" title="Team"></i>
        <i class="floating-icon fas fa-briefcase" title="Business"></i>
        <i class="floating-icon fas fa-chart-line" title="Analytics"></i>
        <i class="floating-icon fas fa-file-invoice-dollar" title="Finance"></i>
        <i class="floating-icon fas fa-calendar-check" title="Scheduling"></i>
        <i class="floating-icon fas fa-handshake" title="Partnership"></i>
        <i class="floating-icon fas fa-tasks" title="Tasks"></i>
        <i class="floating-icon fas fa-id-card" title="Identification"></i>
        <i class="floating-icon fas fa-building" title="Corporate"></i>
        <i class="floating-icon fas fa-chart-pie" title="Statistics"></i>
        <i class="floating-icon fas fa-clock" title="Time Management"></i>
        <i class="floating-icon fas fa-balance-scale" title="Legal"></i>
        <i class="floating-icon fas fa-industry" title="Industry"></i>
        <i class="floating-icon fas fa-calculator" title="Accounting"></i>
        <i class="floating-icon fas fa-user-tie" title="Management"></i>
        <i class="floating-icon fas fa-network-wired" title="Networking"></i>
    </div>

    <div class="hr-pattern pattern-1"></div>
    <div class="hr-pattern pattern-2"></div>
    <div class="hr-pattern pattern-3"></div>

    <div class="grid-lines"></div>
    <div class="dots-pattern"></div>

    <div class="geometric-shape shape-1" style="--rotation: 45deg;"></div>
    <div class="geometric-shape shape-2" style="--rotation: 30deg;"></div>
    <div class="geometric-shape shape-3" style="--rotation: 60deg;"></div>

    <!-- Decorative lines -->
    <div class="decorative-line line-1"></div>
    <div class="decorative-line line-2"></div>

    <div class="container mx-auto px-4 max-w-7xl">
        <!-- Header Section -->
        <div class="mb-8">
            <h1 class="text-2xl font-bold text-gray-800 mb-2">
                <i class="fas fa-users text-blue-600 mr-2"></i>Employee Directory
            </h1>
            <p class="text-gray-600">Manage and view all employee records</p>
        </div>

        <!-- Statistics Dashboard -->
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
            <div class="stats-card stats-total">
                <div class="flex items-center">
                    <div class="w-10 h-10 rounded-lg bg-blue-100 flex items-center justify-center mr-3">
                        <i class="fas fa-users text-blue-600"></i>
                    </div>
                    <div>
                        <p class="text-lg font-bold text-gray-800"><?= $total_employees ?></p>
                        <p class="text-xs text-gray-600">Total Employees</p>
                    </div>
                </div>
            </div>

            <div class="stats-card stats-active">
                <div class="flex items-center">
                    <div class="w-10 h-10 rounded-lg bg-green-100 flex items-center justify-center mr-3">
                        <i class="fas fa-user-check text-green-600"></i>
                    </div>
                    <div>
                        <p class="text-lg font-bold text-gray-800"><?= $active_employees ?></p>
                        <p class="text-xs text-gray-600">Active</p>
                    </div>
                </div>
            </div>

            <div class="stats-card stats-leave">
                <div class="flex items-center">
                    <div class="w-10 h-10 rounded-lg bg-yellow-100 flex items-center justify-center mr-3">
                        <i class="fas fa-umbrella-beach text-yellow-600"></i>
                    </div>
                    <div>
                        <p class="text-lg font-bold text-gray-800"><?= $on_leave ?></p>
                        <p class="text-xs text-gray-600">On Leave</p>
                    </div>
                </div>
            </div>

            <div class="stats-card stats-new">
                <div class="flex items-center">
                    <div class="w-10 h-10 rounded-lg bg-purple-100 flex items-center justify-center mr-3">
                        <i class="fas fa-user-plus text-purple-600"></i>
                    </div>
                    <div>
                        <p class="text-lg font-bold text-gray-800"><?= $new_hires ?></p>
                        <p class="text-xs text-gray-600">New Hires (30 days)</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filters and Search -->
        <div class="bg-white rounded-xl p-5 shadow-sm mb-6">
            <div class="flex flex-col md:flex-row md:items-center gap-4 mb-4">
                <div class="flex-1 relative">
                    <i class="fas fa-search absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400"></i>
                    <form method="GET" action="" class="w-full">
                        <input type="text" name="search" value="<?= htmlspecialchars($search) ?>"
                            placeholder="Search by name, ID, email, or position..."
                            class="w-full pl-10 pr-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none search-box">
                        <input type="hidden" name="status" value="<?= $status_filter ?>">
                        <input type="hidden" name="sort" value="<?= $sort_by ?>">
                    </form>
                </div>

                <div class="flex gap-2">
                    <select onchange="updateFilter('sort', this.value)"
                        class="px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none bg-white">
                        <option value="hire_date_desc" <?= $sort_by == 'hire_date_desc' ? 'selected' : '' ?>>Sort by:
                            Newest</option>
                        <option value="name_asc" <?= $sort_by == 'name_asc' ? 'selected' : '' ?>>Sort by: Name A-Z</option>
                        <option value="salary_desc" <?= $sort_by == 'salary_desc' ? 'selected' : '' ?>>Sort by: Highest
                            Salary</option>
                        <option value="salary_asc" <?= $sort_by == 'salary_asc' ? 'selected' : '' ?>>Sort by: Lowest Salary
                        </option>
                    </select>

                    <a href="add_employee.php"
                        class="px-5 py-2.5 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors flex items-center font-medium shadow-md hover:shadow-lg">
                        <i class="fas fa-user-plus mr-2"></i> Add Employee
                    </a>
                </div>
            </div>

            <!-- Status Filters -->
            <div class="flex flex-wrap gap-2">
                <button onclick="updateFilter('status', 'all')"
                    class="filter-btn <?= $status_filter == 'all' ? 'active' : '' ?>">
                    All (<?= $total_employees ?>)
                </button>
                <button onclick="updateFilter('status', 'Active')"
                    class="filter-btn <?= $status_filter == 'Active' ? 'active' : '' ?>">
                    Active (<?= $active_employees ?>)
                </button>
                <button onclick="updateFilter('status', 'On Leave')"
                    class="filter-btn <?= $status_filter == 'On Leave' ? 'active' : '' ?>">
                    On Leave (<?= $on_leave ?>)
                </button>
                <button onclick="updateFilter('status', 'Contract')"
                    class="filter-btn <?= $status_filter == 'Contract' ? 'active' : '' ?>">
                    Contract
                </button>
                <button onclick="updateFilter('status', 'Inactive')"
                    class="filter-btn <?= $status_filter == 'Inactive' ? 'active' : '' ?>">
                    Inactive
                </button>
            </div>
        </div>

        <!-- Employees Table -->
        <div class="mb-8">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-semibold text-gray-800">
                    Employee Records
                    <span class="text-sm font-normal text-gray-600 ml-2">
                        (Showing <?= count($employees) ?> of <?= $total_count ?>)
                    </span>
                </h2>
            </div>

            <?php if (empty($employees)): ?>
                <div class="empty-state">
                    <i class="fas fa-users text-4xl mb-4"></i>
                    <h3 class="text-xl font-bold mb-2">No Employees Found</h3>
                    <p class="mb-4 opacity-90">
                        <?= empty($search) ? 'Add your first employee to get started!' : 'No employees match your search' ?>
                    </p>
                    <a href="add_employee.php"
                        class="px-4 py-2 bg-white text-blue-600 rounded-lg font-medium hover:bg-opacity-90 transition-all inline-flex items-center shadow-md">
                        <i class="fas fa-user-plus mr-2"></i> Add New Employee
                    </a>
                </div>
            <?php else: ?>
                <div class="employee-table">
                    <!-- Table Header -->
                    <div class="table-header">
                        <div class="column">EMPLOYEE</div>
                        <div class="column">DEPARTMENT</div>
                        <div class="column">POSITION</div>
                        <div class="column">SALARY</div>
                        <div class="column">STATUS</div>
                        <div class="column">JOINED</div>
                        <div class="column">ACTIONS</div>
                    </div>

                    <!-- Table Rows -->
                    <?php foreach ($employees as $employee):
                        $initials = strtoupper(substr($employee['first_name'], 0, 1) . substr($employee['last_name'], 0, 1));
                        $full_name = $employee['first_name'] . ' ' . $employee['last_name'];
                        $status_class = 'status-' . strtolower(str_replace(' ', '-', $employee['employment_status']));
                        ?>
                        <div class="table-row">
                            <div class="column">
                                <div class="employee-info">
                                    <div class="employee-avatar">
                                        <?= $initials ?>
                                    </div>
                                    <div class="employee-details">
                                        <h4><?= $full_name ?></h4>
                                        <p><?= $employee['work_email'] ?></p>
                                        <span class="employee-id"><?= $employee['employee_code'] ?></span>
                                    </div>
                                </div>
                            </div>

                            <div class="column">
                                <span class="department-badge">
                                    <?= $employee['department_name'] ?? 'No Department' ?>
                                </span>
                            </div>

                            <div class="column">
                                <span class="text-sm font-medium text-gray-800">
                                    <?= $employee['position_title'] ?>
                                </span>
                            </div>

                            <div class="column">
                                <span class="salary-display">
                                    <?= number_format($employee['basic_salary'], 0) ?> MWK
                                </span>
                            </div>

                            <div class="column">
                                <span class="status-badge <?= $status_class ?>">
                                    <?= $employee['employment_status'] ?>
                                </span>
                            </div>

                            <div class="column">
                                <span class="text-sm text-gray-700 font-medium">
                                    <?= date('d M Y', strtotime($employee['hire_date'])) ?>
                                </span>
                            </div>

                            <div class="column">
                                <div class="action-buttons">
                                    <a href="view_employee.php?id=<?= $employee['id'] ?>" class="action-btn view-btn"
                                        title="View">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="edit_employee.php?id=<?= $employee['id'] ?>" class="action-btn edit-btn"
                                        title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <button class="action-btn more-btn" title="More">
                                        <i class="fas fa-ellipsis-h"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
            <div class="flex justify-center items-center gap-2 mb-8">
                <?php if ($page > 1): ?>
                    <button onclick="goToPage(<?= $page - 1 ?>)" class="pagination-btn">
                        <i class="fas fa-chevron-left"></i> Previous
                    </button>
                <?php endif; ?>

                <?php
                $start_page = max(1, $page - 2);
                $end_page = min($total_pages, $page + 2);

                if ($start_page > 1): ?>
                    <button onclick="goToPage(1)" class="pagination-btn">1</button>
                    <?php if ($start_page > 2): ?>
                        <span class="px-2 text-gray-400">...</span>
                    <?php endif; ?>
                <?php endif; ?>

                <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                    <button onclick="goToPage(<?= $i ?>)" class="pagination-btn <?= $i == $page ? 'active' : '' ?>">
                        <?= $i ?>
                    </button>
                <?php endfor; ?>

                <?php if ($end_page < $total_pages): ?>
                    <?php if ($end_page < $total_pages - 1): ?>
                        <span class="px-2 text-gray-400">...</span>
                    <?php endif; ?>
                    <button onclick="goToPage(<?= $total_pages ?>)" class="pagination-btn">
                        <?= $total_pages ?>
                    </button>
                <?php endif; ?>

                <?php if ($page < $total_pages): ?>
                    <button onclick="goToPage(<?= $page + 1 ?>)" class="pagination-btn">
                        Next <i class="fas fa-chevron-right"></i>
                    </button>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Quick Actions -->
        <div class="bg-white rounded-xl shadow-sm p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">
                <i class="fas fa-bolt text-blue-600 mr-2"></i> Quick Actions
            </h3>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <a href="add_employee.php" class="quick-action-btn">
                    <div class="flex items-center">
                        <div class="w-10 h-10 rounded-lg bg-blue-100 flex items-center justify-center mr-3">
                            <i class="fas fa-user-plus text-blue-600"></i>
                        </div>
                        <div>
                            <p class="text-sm font-medium text-gray-800">Add Employee</p>
                            <p class="text-xs text-gray-500">Create new record</p>
                        </div>
                    </div>
                </a>

                <a href="reports.php" class="quick-action-btn">
                    <div class="flex items-center">
                        <div class="w-10 h-10 rounded-lg bg-green-100 flex items-center justify-center mr-3">
                            <i class="fas fa-chart-bar text-green-600"></i>
                        </div>
                        <div>
                            <p class="text-sm font-medium text-gray-800">Reports</p>
                            <p class="text-xs text-gray-500">Analytics & insights</p>
                        </div>
                    </div>
                </a>

                <a href="attendance.php" class="quick-action-btn">
                    <div class="flex items-center">
                        <div class="w-10 h-10 rounded-lg bg-purple-100 flex items-center justify-center mr-3">
                            <i class="fas fa-clock text-purple-600"></i>
                        </div>
                        <div>
                            <p class="text-sm font-medium text-gray-800">Attendance</p>
                            <p class="text-xs text-gray-500">Time tracking</p>
                        </div>
                    </div>
                </a>

                <a href="../human_resource.php" class="quick-action-btn">
                    <div class="flex items-center">
                        <div class="w-10 h-10 rounded-lg bg-yellow-100 flex items-center justify-center mr-3">
                            <i class="fas fa-arrow-left text-yellow-600"></i>
                        </div>
                        <div>
                            <p class="text-sm font-medium text-gray-800">Back to HR</p>
                            <p class="text-xs text-gray-500">HR Dashboard</p>
                        </div>
                    </div>
                </a>
            </div>
        </div>
    </div>

    <script>
        function updateFilter(type, value) {
            const url = new URL(window.location.href);
            url.searchParams.set(type, value);
            url.searchParams.set('page', 1);
            window.location.href = url.toString();
        }

        function goToPage(page) {
            const url = new URL(window.location.href);
            url.searchParams.set('page', page);
            window.location.href = url.toString();
        }

        // Auto-submit search on Enter
        document.querySelector('input[name="search"]').addEventListener('keypress', function (e) {
            if (e.key === 'Enter') {
                this.form.submit();
            }
        });

        // Add hover effect to table rows
        document.addEventListener('DOMContentLoaded', function () {
            const rows = document.querySelectorAll('.table-row');
            rows.forEach(row => {
                row.addEventListener('mouseenter', function () {
                    this.style.zIndex = '10';
                });
                row.addEventListener('mouseleave', function () {
                    this.style.zIndex = '1';
                });
            });

            // Initialize tooltips for action buttons
            const actionBtns = document.querySelectorAll('.action-btn');
            actionBtns.forEach(btn => {
                btn.addEventListener('mouseenter', function () {
                    const title = this.getAttribute('title');
                    if (title) {
                        const tooltip = document.createElement('div');
                        tooltip.className = 'fixed px-2 py-1 bg-gray-800 text-white text-xs rounded-md z-50';
                        tooltip.textContent = title;
                        tooltip.style.top = (this.getBoundingClientRect().top - 30) + 'px';
                        tooltip.style.left = (this.getBoundingClientRect().left + this.offsetWidth / 2 - 40) + 'px';
                        tooltip.id = 'tooltip';
                        document.body.appendChild(tooltip);
                    }
                });

                btn.addEventListener('mouseleave', function () {
                    const tooltip = document.getElementById('tooltip');
                    if (tooltip) {
                        tooltip.remove();
                    }
                });
            });
        });
    </script>

</body>

</html>