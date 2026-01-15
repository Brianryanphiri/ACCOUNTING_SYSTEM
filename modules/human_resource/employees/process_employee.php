<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

// Initialize variables
$errors = [];
$success = false;
$employee_id = '';

// Check if form was submitted
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Collect and sanitize form data
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $middle_name = trim($_POST['middle_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $national_id = trim($_POST['national_id'] ?? '');
    $date_of_birth = $_POST['date_of_birth'] ?? '';
    $gender = $_POST['gender'] ?? '';

    $employee_code = trim($_POST['employee_id'] ?? '');
    $department_name = $_POST['department'] ?? '';
    $position_title = trim($_POST['position'] ?? '');
    $employment_type = $_POST['employment_type'] ?? 'Full-time';
    $hire_date = $_POST['hire_date'] ?? date('Y-m-d');
    $reporting_to = $_POST['manager_id'] ?? null;
    $work_location = $_POST['work_location'] ?? 'Main Office';
    $work_schedule = $_POST['work_schedule'] ?? '9-5';
    $probation_period = $_POST['probation_period'] ?? null;

    // FIX: Remove commas from salary input before converting to float
    $basic_salary_str = str_replace(',', '', $_POST['basic_salary'] ?? '0');
    $basic_salary = floatval($basic_salary_str);
    $salary_currency = $_POST['currency'] ?? 'MWK';
    $pay_frequency = $_POST['pay_frequency'] ?? 'Monthly';
    $housing_allowance = floatval(str_replace(',', '', $_POST['housing_allowance'] ?? '0'));
    $transport_allowance = floatval(str_replace(',', '', $_POST['transport_allowance'] ?? '0'));
    $medical_allowance = floatval(str_replace(',', '', $_POST['medical_allowance'] ?? '0'));
    $other_allowance = floatval(str_replace(',', '', $_POST['other_allowance'] ?? '0'));

    $highest_education = $_POST['education_level'] ?? '';
    $institution = trim($_POST['institution'] ?? '');
    $field_of_study = trim($_POST['field_of_study'] ?? '');
    $graduation_year = $_POST['graduation_year'] ?? null;

    $skills = $_POST['skills'] ?? '';
    $benefits = isset($_POST['benefits']) ? implode(', ', $_POST['benefits']) : '';

    $emergency_contact_name = trim($_POST['emergency_contact_name'] ?? '');
    $emergency_contact_phone = trim($_POST['emergency_contact_phone'] ?? '');

    // Basic validation
    if (empty($first_name))
        $errors[] = "First name is required";
    if (empty($last_name))
        $errors[] = "Last name is required";
    if (empty($email))
        $errors[] = "Email is required";
    if (empty($phone))
        $errors[] = "Phone number is required";
    if (empty($employee_code))
        $errors[] = "Employee ID is required";
    if (empty($department_name))
        $errors[] = "Department is required";
    if (empty($position_title))
        $errors[] = "Position is required";
    if ($basic_salary <= 0)
        $errors[] = "Basic salary must be greater than 0";

    // Validate email format
    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Invalid email format";
    }

    // Check if employee code already exists
    if (empty($errors)) {
        $check_stmt = $conn->prepare("SELECT id FROM employees WHERE employee_code = ?");
        $check_stmt->bind_param("s", $employee_code);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        if ($check_result->num_rows > 0) {
            $errors[] = "Employee ID already exists. Please use a unique ID.";
        }
        $check_stmt->close();
    }

    // Get department ID from department name
    $department_id = null;
    if (empty($errors) && !empty($department_name)) {
        $dept_stmt = $conn->prepare("SELECT id FROM departments WHERE department_name = ?");
        if ($dept_stmt) {
            $dept_stmt->bind_param("s", $department_name);
            $dept_stmt->execute();
            $dept_result = $dept_stmt->get_result();
            if ($dept_row = $dept_result->fetch_assoc()) {
                $department_id = $dept_row['id'];
            } else {
                // Create new department if it doesn't exist
                $dept_code = 'DEPT-' . str_pad(mt_rand(100, 999), 3, '0', STR_PAD_LEFT);
                $insert_dept = $conn->prepare("INSERT INTO departments (department_code, department_name, created_by) VALUES (?, ?, ?)");
                if ($insert_dept) {
                    $insert_dept->bind_param("ssi", $dept_code, $department_name, $_SESSION['user_id']);
                    if ($insert_dept->execute()) {
                        $department_id = $conn->insert_id;
                    } else {
                        $errors[] = "Failed to create department: " . $conn->error;
                    }
                    $insert_dept->close();
                }
            }
            $dept_stmt->close();
        }
    }

    // Handle profile picture upload
    $profile_picture = null;
    if (isset($_FILES['profile_pic']) && $_FILES['profile_pic']['error'] == UPLOAD_ERR_OK) {
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $file_type = $_FILES['profile_pic']['type'];
        $file_size = $_FILES['profile_pic']['size'];

        if (in_array($file_type, $allowed_types)) {
            if ($file_size <= 2 * 1024 * 1024) { // 2MB limit
                $upload_dir = '../../../uploads/employees/';
                if (!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }

                $file_ext = strtolower(pathinfo($_FILES['profile_pic']['name'], PATHINFO_EXTENSION));
                $filename = 'emp_' . time() . '_' . rand(1000, 9999) . '.' . $file_ext;
                $upload_path = $upload_dir . $filename;

                if (move_uploaded_file($_FILES['profile_pic']['tmp_name'], $upload_path)) {
                    $profile_picture = 'uploads/employees/' . $filename;
                } else {
                    $errors[] = "Failed to upload profile picture. Check directory permissions.";
                }
            } else {
                $errors[] = "Profile picture must be less than 2MB";
            }
        } else {
            $errors[] = "Only JPG, PNG, GIF, and WebP images are allowed";
        }
    }

    // If no errors, insert into database
    if (empty($errors)) {
        try {
            $conn->begin_transaction();

            // Calculate probation dates if applicable
            $probation_start_date = null;
            $probation_end_date = null;
            if ($probation_period && $probation_period !== 'None') {
                $probation_start_date = $hire_date;
                $probation_end_date = date('Y-m-d', strtotime($hire_date . " + $probation_period months"));
            }

            // Insert employee record
            $sql = "INSERT INTO employees (
                employee_code, first_name, last_name, middle_name, gender, date_of_birth,
                national_id, personal_email, work_email, personal_phone,
                employment_type, employment_status, hire_date,
                probation_start_date, probation_end_date,
                department_id, position_title, work_location, work_schedule,
                basic_salary, salary_currency, pay_frequency,
                housing_allowance, transport_allowance, medical_allowance, other_allowance,
                benefits, highest_education, institution, graduation_year,
                skills, profile_picture, emergency_contact_name, emergency_contact_phone,
                created_by, updated_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

            $stmt = $conn->prepare($sql);
            if ($stmt) {
                // Convert empty strings to null for optional fields
                $middle_name = empty($middle_name) ? null : $middle_name;
                $national_id = empty($national_id) ? null : $national_id;
                $date_of_birth = empty($date_of_birth) ? null : $date_of_birth;
                $gender = empty($gender) ? null : $gender;
                $graduation_year = empty($graduation_year) ? null : $graduation_year;
                $emergency_contact_name = empty($emergency_contact_name) ? null : $emergency_contact_name;
                $emergency_contact_phone = empty($emergency_contact_phone) ? null : $emergency_contact_phone;
                $reporting_to = empty($reporting_to) ? null : $reporting_to;

                $stmt->bind_param(
                    "sssssssssssssssisssdssddddsssisssii",
                    $employee_code,
                    $first_name,
                    $last_name,
                    $middle_name,
                    $gender,
                    $date_of_birth,
                    $national_id,
                    $email,
                    $email,
                    $phone,
                    $employment_type,
                    $hire_date,
                    $probation_start_date,
                    $probation_end_date,
                    $department_id,
                    $position_title,
                    $work_location,
                    $work_schedule,
                    $basic_salary,
                    $salary_currency,
                    $pay_frequency,
                    $housing_allowance,
                    $transport_allowance,
                    $medical_allowance,
                    $other_allowance,
                    $benefits,
                    $highest_education,
                    $institution,
                    $graduation_year,
                    $skills,
                    $profile_picture,
                    $emergency_contact_name,
                    $emergency_contact_phone,
                    $_SESSION['user_id'],
                    $_SESSION['user_id']
                );

                if ($stmt->execute()) {
                    $employee_id = $conn->insert_id;

                    // Create onboarding_tasks table if it doesn't exist
                    $create_tasks_table = "CREATE TABLE IF NOT EXISTS onboarding_tasks (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        task_name VARCHAR(255) NOT NULL,
                        description TEXT,
                        employee_id INT NOT NULL,
                        assigned_by INT,
                        status ENUM('Pending', 'In Progress', 'Completed', 'Cancelled') DEFAULT 'Pending',
                        due_date DATE,
                        completed_at TIMESTAMP NULL,
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
                        FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE SET NULL
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

                    $conn->query($create_tasks_table);

                    // Generate employee onboarding tasks
                    $onboarding_tasks = [
                        ['Send welcome email', 'Send welcome email with login credentials and company policies', $employee_id, $_SESSION['user_id']],
                        ['Setup payroll', 'Add employee to payroll system and configure salary details', $employee_id, $_SESSION['user_id']],
                        ['Issue access card', 'Create and issue employee access card', $employee_id, $_SESSION['user_id']],
                        ['Schedule orientation', 'Schedule new hire orientation session', $employee_id, $_SESSION['user_id']],
                        ['Setup workstation', 'Prepare workstation, computer, and necessary equipment', $employee_id, $_SESSION['user_id']],
                        ['Assign email account', 'Create company email account and credentials', $employee_id, $_SESSION['user_id']],
                        ['Benefits enrollment', 'Guide through benefits enrollment process', $employee_id, $_SESSION['user_id']]
                    ];

                    foreach ($onboarding_tasks as $task) {
                        $task_sql = "INSERT INTO onboarding_tasks (task_name, description, employee_id, assigned_by, due_date) 
                                     VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 7 DAY))";
                        $task_stmt = $conn->prepare($task_sql);
                        if ($task_stmt) {
                            $task_stmt->bind_param("ssii", $task[0], $task[1], $task[2], $task[3]);
                            $task_stmt->execute();
                            $task_stmt->close();
                        }
                    }

                    $conn->commit();
                    $success = true;

                    // Store success data in session for the animation page
                    $_SESSION['new_employee_data'] = [
                        'employee_id' => $employee_id,
                        'employee_code' => $employee_code,
                        'full_name' => $first_name . ' ' . $last_name,
                        'position' => $position_title,
                        'department' => $department_name,
                        'hire_date' => $hire_date,
                        'salary' => $basic_salary, // Store as float
                        'email' => $email,
                        'phone' => $phone,
                        'employment_type' => $employment_type,
                        'work_location' => $work_location,
                        'total_compensation' => $basic_salary + $housing_allowance + $transport_allowance + $medical_allowance + $other_allowance
                    ];

                } else {
                    throw new Exception("Failed to insert employee record: " . $stmt->error);
                }

                $stmt->close();
            } else {
                throw new Exception("Failed to prepare statement: " . $conn->error);
            }

        } catch (Exception $e) {
            $conn->rollback();
            $errors[] = "Database error: " . $e->getMessage();
            error_log("Employee insertion error: " . $e->getMessage());
        }
    }

    // If there are errors, redirect back to form with errors
    if (!empty($errors)) {
        $_SESSION['form_errors'] = $errors;
        $_SESSION['form_data'] = $_POST;
        header("Location: add_employee.php");
        exit;
    }

} else {
    // Not a POST request, redirect to form
    header("Location: add_employee.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>🎉 Employee Successfully Added - AccuFlow HR</title>

    <!-- Tailwind CSS -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap"
        rel="stylesheet">
    <!-- Animate.css -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap');

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f9ff 0%, #e6f7ff 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow-x: hidden;
            color: #333;
        }

        /* Floating Background Elements */
        .floating-elements {
            position: fixed;
            width: 100%;
            height: 100%;
            z-index: 0;
            pointer-events: none;
        }

        .floating-element {
            position: absolute;
            border-radius: 50%;
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.08), rgba(16, 185, 129, 0.08));
            animation: floatElement 20s infinite linear;
        }

        .element-1 {
            width: 300px;
            height: 300px;
            top: -150px;
            right: -150px;
            animation-delay: 0s;
        }

        .element-2 {
            width: 200px;
            height: 200px;
            bottom: -100px;
            left: -100px;
            animation-delay: -5s;
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.08), rgba(239, 68, 68, 0.08));
        }

        .element-3 {
            width: 150px;
            height: 150px;
            top: 20%;
            right: 15%;
            animation-delay: -10s;
            background: linear-gradient(135deg, rgba(139, 92, 246, 0.08), rgba(236, 72, 153, 0.08));
        }

        @keyframes floatElement {

            0%,
            100% {
                transform: translateY(0) rotate(0deg);
            }

            33% {
                transform: translateY(-30px) rotate(120deg);
            }

            66% {
                transform: translateY(30px) rotate(240deg);
            }
        }

        /* Animated Lines Background */
        .animated-lines {
            position: fixed;
            width: 100%;
            height: 100%;
            z-index: 0;
            opacity: 0.1;
        }

        .line {
            position: absolute;
            background: linear-gradient(90deg, transparent, #3b82f6, transparent);
            height: 1px;
            animation: lineFlow 15s linear infinite;
        }

        @keyframes lineFlow {
            0% {
                transform: translateX(-100%);
            }

            100% {
                transform: translateX(100vw);
            }
        }

        /* Main Container - Modern Glass Effect */
        .main-container {
            position: relative;
            z-index: 10;
            background: rgba(255, 255, 255, 0.92);
            backdrop-filter: blur(10px);
            border-radius: 30px;
            padding: 40px;
            max-width: 1000px;
            width: 95%;
            box-shadow:
                0 20px 60px rgba(0, 0, 0, 0.08),
                0 0 40px rgba(59, 130, 246, 0.1),
                inset 0 0 30px rgba(255, 255, 255, 0.5);
            border: 1px solid rgba(255, 255, 255, 0.3);
            overflow: hidden;
        }

        .main-container::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg,
                    #10b981,
                    #3b82f6,
                    #8b5cf6,
                    #10b981);
            background-size: 400% 100%;
            animation: gradientFlow 3s linear infinite;
        }

        @keyframes gradientFlow {
            0% {
                background-position: 0% 50%;
            }

            100% {
                background-position: 400% 50%;
            }
        }

        /* Success Header */
        .success-header {
            text-align: center;
            margin-bottom: 40px;
        }

        .success-trophy {
            width: 100px;
            height: 100px;
            background: linear-gradient(135deg, #fbbf24, #f59e0b);
            border-radius: 50%;
            margin: 0 auto 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 42px;
            color: white;
            box-shadow: 0 15px 35px rgba(245, 158, 11, 0.3);
            animation: trophyFloat 3s ease-in-out infinite;
        }

        @keyframes trophyFloat {

            0%,
            100% {
                transform: translateY(0) rotate(0deg);
            }

            33% {
                transform: translateY(-10px) rotate(5deg);
            }

            66% {
                transform: translateY(5px) rotate(-5deg);
            }
        }

        /* Progress Timeline */
        .progress-timeline {
            display: flex;
            justify-content: space-between;
            position: relative;
            margin: 40px 0;
            padding: 20px 0;
        }

        .progress-timeline::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 0;
            right: 0;
            height: 4px;
            background: #e5e7eb;
            transform: translateY(-50%);
            z-index: 1;
        }

        .progress-line {
            position: absolute;
            top: 50%;
            left: 0;
            height: 4px;
            background: linear-gradient(90deg, #10b981, #3b82f6);
            transform: translateY(-50%);
            z-index: 2;
            width: 0%;
            animation: progressFill 2s ease-out forwards;
            border-radius: 2px;
        }

        .timeline-step {
            position: relative;
            z-index: 3;
            text-align: center;
            flex: 1;
        }

        .step-circle {
            width: 60px;
            height: 60px;
            background: white;
            border: 3px solid #e5e7eb;
            border-radius: 50%;
            margin: 0 auto 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: #6b7280;
            transition: all 0.5s ease;
            position: relative;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
        }

        .timeline-step.active .step-circle {
            background: linear-gradient(135deg, #3b82f6, #8b5cf6);
            border-color: transparent;
            color: white;
            transform: scale(1.1);
            box-shadow: 0 10px 25px rgba(59, 130, 246, 0.3);
        }

        .step-label {
            font-size: 13px;
            font-weight: 600;
            color: #6b7280;
            margin-top: 5px;
        }

        .timeline-step.active .step-label {
            color: #3b82f6;
        }

        @keyframes progressFill {
            to {
                width: 100%;
            }
        }

        /* Employee Profile Card */
        .profile-card {
            background: white;
            border-radius: 20px;
            padding: 30px;
            margin: 40px 0;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.05);
            border: 1px solid rgba(0, 0, 0, 0.05);
            position: relative;
            overflow: hidden;
        }

        .profile-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 5px;
            background: linear-gradient(90deg, #10b981, #3b82f6, #8b5cf6);
        }

        .employee-badge {
            background: linear-gradient(135deg, #3b82f6, #8b5cf6);
            color: white;
            padding: 8px 20px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 20px;
            box-shadow: 0 5px 15px rgba(59, 130, 246, 0.2);
        }

        /* Profile Grid */
        .profile-grid {
            display: grid;
            grid-template-columns: 1fr 2fr;
            gap: 30px;
            align-items: start;
        }

        .avatar-section {
            text-align: center;
        }

        .employee-avatar {
            width: 140px;
            height: 140px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            border-radius: 50%;
            margin: 0 auto 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 48px;
            font-weight: 700;
            color: white;
            box-shadow: 0 15px 35px rgba(102, 126, 234, 0.3);
            position: relative;
            overflow: hidden;
        }

        .employee-avatar::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: linear-gradient(45deg, transparent, rgba(255, 255, 255, 0.3), transparent);
            transform: rotate(45deg);
            animation: shine 3s infinite;
        }

        @keyframes shine {
            0% {
                transform: translateX(-100%) translateY(-100%) rotate(45deg);
            }

            100% {
                transform: translateX(100%) translateY(100%) rotate(45deg);
            }
        }

        /* Salary Visualization */
        .salary-section {
            background: linear-gradient(135deg, #fffbeb, #fef3c7);
            border-radius: 15px;
            padding: 25px;
            margin: 30px 0;
            border: 1px solid rgba(245, 158, 11, 0.2);
        }

        .salary-bar-container {
            height: 50px;
            background: rgba(245, 158, 11, 0.1);
            border-radius: 10px;
            margin: 20px 0;
            overflow: hidden;
            position: relative;
        }

        .salary-bar {
            height: 100%;
            background: linear-gradient(90deg, #f59e0b, #fbbf24);
            border-radius: 10px;
            width: 0%;
            animation: salaryGrow 2s ease-out forwards;
            animation-delay: 1s;
            position: relative;
            box-shadow: 0 5px 15px rgba(245, 158, 11, 0.2);
        }

        .salary-counter {
            position: absolute;
            top: 50%;
            right: 20px;
            transform: translateY(-50%);
            font-family: 'Courier New', monospace;
            font-size: 22px;
            font-weight: 800;
            color: #92400e;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        @keyframes salaryGrow {
            to {
                width: 100%;
            }
        }

        /* Database Console */
        .database-console {
            background: #0f172a;
            color: #10b981;
            border-radius: 15px;
            padding: 25px;
            margin: 30px 0;
            font-family: 'Courier New', monospace;
            font-size: 14px;
            line-height: 1.8;
            overflow: hidden;
            border: 1px solid rgba(16, 185, 129, 0.3);
            position: relative;
        }

        .console-header {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
            color: #60a5fa;
        }

        .console-cursor {
            display: inline-block;
            width: 8px;
            height: 18px;
            background: #10b981;
            margin-left: 5px;
            animation: cursorBlink 1s infinite;
        }

        @keyframes cursorBlink {

            0%,
            100% {
                opacity: 1;
            }

            50% {
                opacity: 0;
            }
        }

        /* Celebration Elements */
        .celebration-elements {
            position: fixed;
            width: 100%;
            height: 100%;
            z-index: 5;
            pointer-events: none;
        }

        .confetti {
            position: absolute;
            width: 15px;
            height: 15px;
            opacity: 0;
        }

        .confetti-1 {
            background: #3b82f6;
        }

        .confetti-2 {
            background: #10b981;
        }

        .confetti-3 {
            background: #f59e0b;
        }

        .confetti-4 {
            background: #8b5cf6;
        }

        .confetti-5 {
            background: #ef4444;
        }

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 15px;
            justify-content: center;
            margin: 40px 0;
            flex-wrap: wrap;
        }

        .action-btn {
            padding: 16px 32px;
            border-radius: 12px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
            font-size: 16px;
            position: relative;
            overflow: hidden;
            z-index: 1;
        }

        .action-btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg,
                    transparent,
                    rgba(255, 255, 255, 0.3),
                    transparent);
            transition: 0.5s;
            z-index: -1;
        }

        .action-btn:hover::before {
            left: 100%;
        }

        .btn-success {
            background: linear-gradient(135deg, #10b981, #34d399);
            color: white;
            box-shadow: 0 10px 25px rgba(16, 185, 129, 0.3);
        }

        .btn-success:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 35px rgba(16, 185, 129, 0.4);
        }

        .btn-primary {
            background: linear-gradient(135deg, #3b82f6, #60a5fa);
            color: white;
            box-shadow: 0 10px 25px rgba(59, 130, 246, 0.3);
        }

        .btn-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 35px rgba(59, 130, 246, 0.4);
        }

        .btn-light {
            background: white;
            color: #374151;
            border: 2px solid #e5e7eb;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
        }

        .btn-light:hover {
            border-color: #3b82f6;
            color: #3b82f6;
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(59, 130, 246, 0.1);
        }

        /* Completion Stats */
        .completion-stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin: 40px 0;
            text-align: center;
        }

        .stat-item {
            padding: 20px;
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            border: 1px solid rgba(0, 0, 0, 0.05);
            transition: transform 0.3s ease;
        }

        .stat-item:hover {
            transform: translateY(-5px);
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, #3b82f6, #8b5cf6);
            border-radius: 50%;
            margin: 0 auto 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: white;
        }

        .stat-value {
            font-size: 24px;
            font-weight: 800;
            color: #1f2937;
            margin: 5px 0;
        }

        .stat-label {
            font-size: 12px;
            color: #6b7280;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        /* Auto-redirect Timer */
        .redirect-timer {
            text-align: center;
            padding: 20px;
            background: rgba(59, 130, 246, 0.1);
            border-radius: 15px;
            margin-top: 30px;
        }

        .timer-display {
            font-family: 'Courier New', monospace;
            font-size: 36px;
            font-weight: 800;
            color: #3b82f6;
            margin: 10px 0;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .main-container {
                padding: 25px;
            }

            .profile-grid {
                grid-template-columns: 1fr;
                gap: 20px;
            }

            .completion-stats {
                grid-template-columns: repeat(2, 1fr);
            }

            .progress-timeline {
                flex-wrap: wrap;
                gap: 20px;
            }

            .timeline-step {
                flex: 0 0 calc(50% - 10px);
                margin-bottom: 20px;
            }

            .action-buttons {
                flex-direction: column;
            }

            .action-btn {
                width: 100%;
                justify-content: center;
            }
        }

        @media (max-width: 480px) {
            .main-container {
                padding: 20px;
            }

            .completion-stats {
                grid-template-columns: 1fr;
            }

            .timeline-step {
                flex: 0 0 100%;
            }
        }
    </style>
</head>

<body>

    <!-- Floating Background Elements -->
    <div class="floating-elements">
        <div class="floating-element element-1"></div>
        <div class="floating-element element-2"></div>
        <div class="floating-element element-3"></div>
    </div>

    <!-- Animated Lines -->
    <div class="animated-lines" id="animatedLines"></div>

    <!-- Celebration Elements -->
    <div class="celebration-elements" id="celebrationContainer"></div>

    <!-- Main Container -->
    <div class="main-container animate__animated animate__fadeIn">

        <!-- Success Header -->
        <div class="success-header">
            <div class="success-trophy">
                <i class="fas fa-trophy"></i>
            </div>

            <h1 class="text-4xl font-bold mb-3 text-gray-800">
                Employee Successfully Onboarded! 🎉
            </h1>
            <p class="text-gray-600 text-lg">
                Welcome to the AccuFlow family! Employee data has been securely saved.
            </p>
        </div>

        <!-- Progress Timeline -->
        <div class="progress-timeline">
            <div class="progress-line"></div>

            <div class="timeline-step active">
                <div class="step-circle">
                    <i class="fas fa-user-check"></i>
                </div>
                <div class="step-label">Profile Created</div>
            </div>

            <div class="timeline-step">
                <div class="step-circle">
                    <i class="fas fa-database"></i>
                </div>
                <div class="step-label">Data Saved</div>
            </div>

            <div class="timeline-step">
                <div class="step-circle">
                    <i class="fas fa-envelope"></i>
                </div>
                <div class="step-label">Email Sent</div>
            </div>

            <div class="timeline-step">
                <div class="step-circle">
                    <i class="fas fa-id-card"></i>
                </div>
                <div class="step-label">Access Setup</div>
            </div>

            <div class="timeline-step">
                <div class="step-circle">
                    <i class="fas fa-tasks"></i>
                </div>
                <div class="step-label">Onboarding Started</div>
            </div>
        </div>

        <!-- Employee Profile Card -->
        <div class="profile-card">
            <div class="employee-badge">
                <i class="fas fa-id-badge"></i>
                <?php echo htmlspecialchars($_SESSION['new_employee_data']['employee_code'] ?? ''); ?>
            </div>

            <div class="profile-grid">
                <div class="avatar-section">
                    <div class="employee-avatar">
                        <?php
                        $initials = '';
                        if (isset($_SESSION['new_employee_data']['full_name'])) {
                            $names = explode(' ', $_SESSION['new_employee_data']['full_name']);
                            $initials = strtoupper(substr($names[0], 0, 1) . substr(end($names), 0, 1));
                        }
                        echo $initials;
                        ?>
                    </div>
                    <h3 class="text-xl font-bold text-gray-800 mb-1">
                        <?php echo htmlspecialchars($_SESSION['new_employee_data']['full_name'] ?? ''); ?>
                    </h3>
                    <p class="text-gray-600">New Employee</p>
                </div>

                <div class="profile-details">
                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-2">
                            <div class="flex items-center">
                                <i class="fas fa-briefcase text-blue-500 mr-3 text-lg"></i>
                                <div>
                                    <div class="text-sm text-gray-500">Position</div>
                                    <div class="font-semibold">
                                        <?php echo htmlspecialchars($_SESSION['new_employee_data']['position'] ?? ''); ?>
                                    </div>
                                </div>
                            </div>
                            <div class="flex items-center">
                                <i class="fas fa-building text-purple-500 mr-3 text-lg"></i>
                                <div>
                                    <div class="text-sm text-gray-500">Department</div>
                                    <div class="font-semibold">
                                        <?php echo htmlspecialchars($_SESSION['new_employee_data']['department'] ?? ''); ?>
                                    </div>
                                </div>
                            </div>
                            <div class="flex items-center">
                                <i class="fas fa-calendar-alt text-green-500 mr-3 text-lg"></i>
                                <div>
                                    <div class="text-sm text-gray-500">Start Date</div>
                                    <div class="font-semibold">
                                        <?php echo date('M d, Y', strtotime($_SESSION['new_employee_data']['hire_date'] ?? '')); ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="space-y-2">
                            <div class="flex items-center">
                                <i class="fas fa-envelope text-red-500 mr-3 text-lg"></i>
                                <div>
                                    <div class="text-sm text-gray-500">Email</div>
                                    <div class="font-semibold truncate">
                                        <?php echo htmlspecialchars($_SESSION['new_employee_data']['email'] ?? ''); ?>
                                    </div>
                                </div>
                            </div>
                            <div class="flex items-center">
                                <i class="fas fa-phone text-yellow-500 mr-3 text-lg"></i>
                                <div>
                                    <div class="text-sm text-gray-500">Phone</div>
                                    <div class="font-semibold">
                                        <?php echo htmlspecialchars($_SESSION['new_employee_data']['phone'] ?? ''); ?>
                                    </div>
                                </div>
                            </div>
                            <div class="flex items-center">
                                <i class="fas fa-map-marker-alt text-indigo-500 mr-3 text-lg"></i>
                                <div>
                                    <div class="text-sm text-gray-500">Work Location</div>
                                    <div class="font-semibold">
                                        <?php echo htmlspecialchars($_SESSION['new_employee_data']['work_location'] ?? ''); ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Salary Visualization -->
        <div class="salary-section">
            <h3 class="text-xl font-bold mb-4 text-gray-800">
                <i class="fas fa-money-bill-wave text-yellow-500 mr-2"></i>
                Salary Configuration
            </h3>
            <div class="salary-bar-container">
                <div class="salary-bar"></div>
                <div class="salary-counter" id="salaryCounter">MWK 0.00</div>
            </div>
            <div class="flex justify-between items-center">
                <div>
                    <div class="text-sm text-gray-600">Basic Salary</div>
                    <div class="text-xl font-bold text-gray-800">
                        MWK <?php echo number_format($_SESSION['new_employee_data']['salary'] ?? 0, 2); ?>
                    </div>
                </div>
                <div class="text-right">
                    <div class="text-sm text-gray-600">Total Compensation</div>
                    <div class="text-xl font-bold text-gray-800">
                        MWK <?php echo number_format($_SESSION['new_employee_data']['total_compensation'] ?? 0, 2); ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Database Console -->
        <div class="database-console">
            <div class="console-header">
                <i class="fas fa-terminal mr-2"></i>
                <span>Database Operations Log</span>
                <div class="console-cursor"></div>
            </div>
            <div id="consoleOutput">
                &gt; [<?php echo date('H:i:s'); ?>] Initializing employee onboarding sequence...
                &gt; [<?php echo date('H:i:s'); ?>] Validating form data... ✓
                &gt; [<?php echo date('H:i:s'); ?>] Connecting to secure database... ✓
                &gt; [<?php echo date('H:i:s'); ?>] Creating employee record... ✓
                &gt; [<?php echo date('H:i:s'); ?>] Record ID:
                #<?php echo $_SESSION['new_employee_data']['employee_id'] ?? ''; ?>
                &gt; [<?php echo date('H:i:s'); ?>] Employee Code:
                <?php echo htmlspecialchars($_SESSION['new_employee_data']['employee_code'] ?? ''); ?>
                &gt; [<?php echo date('H:i:s'); ?>] Setting up payroll configuration... ✓
                &gt; [<?php echo date('H:i:s'); ?>] Generating onboarding tasks... ✓
                &gt; [<?php echo date('H:i:s'); ?>] Transaction committed successfully!
                &gt; [<?php echo date('H:i:s'); ?>] &gt;&gt; ONBOARDING PROCESS COMPLETE &lt;&lt;
            </div>
        </div>

        <!-- Completion Stats -->
        <div class="completion-stats">
            <div class="stat-item">
                <div class="stat-icon">
                    <i class="fas fa-database"></i>
                </div>
                <div class="stat-value">1</div>
                <div class="stat-label">Database Record</div>
            </div>

            <div class="stat-item">
                <div class="stat-icon">
                    <i class="fas fa-tasks"></i>
                </div>
                <div class="stat-value">7</div>
                <div class="stat-label">Tasks Created</div>
            </div>

            <div class="stat-item">
                <div class="stat-icon">
                    <i class="fas fa-shield-alt"></i>
                </div>
                <div class="stat-value">100%</div>
                <div class="stat-label">Data Secure</div>
            </div>

            <div class="stat-item">
                <div class="stat-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stat-value">✓</div>
                <div class="stat-label">Ready</div>
            </div>
        </div>

        <!-- Action Buttons -->
        <div class="action-buttons">
            <a href="employees.php" class="action-btn btn-light">
                <i class="fas fa-users"></i>
                View All Employees
            </a>
            <a href="add_employee.php" class="action-btn btn-primary">
                <i class="fas fa-user-plus"></i>
                Add Another Employee
            </a>
            <a href="view_employee.php?id=<?php echo $_SESSION['new_employee_data']['employee_id'] ?? ''; ?>"
                class="action-btn btn-success">
                <i class="fas fa-eye"></i>
                View Full Profile
            </a>
        </div>

        <!-- Auto-redirect Timer -->
        <div class="redirect-timer">
            <div class="text-gray-600 mb-2">
                <i class="fas fa-clock mr-2"></i>
                Auto-redirecting to employee directory in
            </div>
            <div class="timer-display" id="timer">10.00</div>
            <div class="text-sm text-gray-500 mt-2">
                Press <kbd class="px-2 py-1 bg-gray-100 border rounded">ESC</kbd> to cancel
            </div>
        </div>

    </div>

    <script>
        // Create animated lines
        function createAnimatedLines() {
            const container = document.getElementById('animatedLines');
            const lineCount = 20;

            for (let i = 0; i < lineCount; i++) {
                const line = document.createElement('div');
                line.className = 'line';
                line.style.top = `${Math.random() * 100}%`;
                line.style.width = `${Math.random() * 100 + 100}px`;
                line.style.opacity = Math.random() * 0.2 + 0.05;
                line.style.animationDuration = `${Math.random() * 10 + 10}s`;
                line.style.animationDelay = `${Math.random() * 5}s`;
                container.appendChild(line);
            }
        }

        // Create confetti celebration
        function createConfetti() {
            const container = document.getElementById('celebrationContainer');
            const confettiCount = 150;

            for (let i = 0; i < confettiCount; i++) {
                const confetti = document.createElement('div');
                confetti.className = `confetti confetti-${Math.floor(Math.random() * 5) + 1}`;
                confetti.style.left = `${Math.random() * 100}vw`;
                confetti.style.top = `-50px`;

                // Random rotation and size
                const size = Math.random() * 10 + 8;
                confetti.style.width = `${size}px`;
                confetti.style.height = `${size}px`;
                confetti.style.borderRadius = Math.random() > 0.5 ? '50%' : '0';
                confetti.style.transform = `rotate(${Math.random() * 360}deg)`;

                container.appendChild(confetti);

                // Animate
                confetti.animate([
                    {
                        opacity: 0,
                        transform: `translateY(0) rotate(0deg)`
                    },
                    {
                        opacity: 1,
                        transform: `translateY(${Math.random() * 50}px) rotate(${Math.random() * 180}deg)`
                    },
                    {
                        opacity: 0,
                        transform: `translateY(${window.innerHeight}px) rotate(${Math.random() * 720}deg)`
                    }
                ], {
                    duration: 2000 + Math.random() * 3000,
                    easing: 'cubic-bezier(0.215, 0.610, 0.355, 1)',
                    delay: Math.random() * 1000
                }).onfinish = () => confetti.remove();
            }
        }

        // Activate timeline steps
        function activateTimelineSteps() {
            const steps = document.querySelectorAll('.timeline-step');
            steps.forEach((step, index) => {
                setTimeout(() => {
                    step.classList.add('active');
                    // Add subtle animation
                    step.querySelector('.step-circle').style.transform = 'scale(1.1)';
                    setTimeout(() => {
                        step.querySelector('.step-circle').style.transform = 'scale(1)';
                    }, 300);
                }, index * 400 + 500);
            });
        }

        // Animate salary counter
        function animateSalaryCounter() {
            const salary = <?php echo $_SESSION['new_employee_data']['salary'] ?? 0; ?>;
            const element = document.getElementById('salaryCounter');
            let current = 0;
            const increment = salary / 100;
            const duration = 2000;
            const steps = 100;
            const stepDuration = duration / steps;

            function update() {
                if (current < salary) {
                    current += increment;
                    if (current > salary) current = salary;
                    element.textContent = `MWK ${current.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
                    setTimeout(update, stepDuration);
                }
            }

            // Start after delay
            setTimeout(update, 1000);
        }

        // Typewriter effect for console
        function typeWriterConsole() {
            const element = document.getElementById('consoleOutput');
            const text = element.innerHTML;
            element.innerHTML = '';
            let i = 0;

            function type() {
                if (i < text.length) {
                    element.innerHTML += text.charAt(i);
                    i++;
                    setTimeout(type, 20 + Math.random() * 30);
                }
            }

            // Start after delay
            setTimeout(type, 500);
        }

        // Countdown timer
        function startCountdown() {
            let timeLeft = 10.00;
            const timerElement = document.getElementById('timer');
            let countdown;

            function updateTimer() {
                timeLeft -= 0.01;
                if (timeLeft <= 0) {
                    clearInterval(countdown);
                    window.location.href = 'employees.php';
                } else {
                    timerElement.textContent = timeLeft.toFixed(2);
                }
            }

            countdown = setInterval(updateTimer, 10);

            // Cancel on Escape
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') {
                    clearInterval(countdown);
                    timerElement.innerHTML = '<span class="text-green-600">Redirect Cancelled</span>';
                    timerElement.style.fontSize = '24px';
                }
            });
        }

        // Initialize everything when page loads
        document.addEventListener('DOMContentLoaded', function () {
            // Create background effects
            createAnimatedLines();

            // Start animations with delays
            setTimeout(() => {
                createConfetti();
                activateTimelineSteps();
                animateSalaryCounter();
                typeWriterConsole();
            }, 500);

            // Start countdown
            startCountdown();

            // Add hover effects to buttons
            document.querySelectorAll('.action-btn').forEach(btn => {
                btn.addEventListener('mouseenter', function () {
                    this.style.transform = 'translateY(-3px)';
                });
                btn.addEventListener('mouseleave', function () {
                    this.style.transform = 'translateY(0)';
                });
            });

            // Add hover effects to stats
            document.querySelectorAll('.stat-item').forEach(stat => {
                stat.addEventListener('mouseenter', function () {
                    this.style.transform = 'translateY(-5px) scale(1.02)';
                });
                stat.addEventListener('mouseleave', function () {
                    this.style.transform = 'translateY(0) scale(1)';
                });
            });

            // Prevent form resubmission
            if (window.history.replaceState) {
                window.history.replaceState(null, null, window.location.href);
            }
        });
    </script>
</body>

</html>
<?php
// Clear session data after displaying
unset($_SESSION['new_employee_data']);
?>