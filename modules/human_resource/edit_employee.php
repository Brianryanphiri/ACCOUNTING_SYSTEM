<?php
// Start the session to access session variables
session_start();

// Check if the user is not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit;
}

// Get the user ID from the session
$user_id = $_SESSION['user_id'];

// Initialize variables for form data and messages
$employee = null;
$success_message = '';
$error_message = '';

$servername = "localhost";
$username_db = "root";
$password_db = "";
$dbname = "accounting_system";

try {
    // Create a new PDO instance
    $conn = new PDO("mysql:host=$servername;dbname=$dbname", $username_db, $password_db);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // --- Step 1: Handle form submission (Update the record) ---
    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        // Sanitize and validate the ID
        $employee_id_to_edit = filter_input(INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT);

        // Sanitize all form data
        $full_name = filter_input(INPUT_POST, 'full_name', FILTER_SANITIZE_STRING);
        $date_of_birth = filter_input(INPUT_POST, 'date_of_birth', FILTER_SANITIZE_STRING);
        $gender = filter_input(INPUT_POST, 'gender', FILTER_SANITIZE_STRING);
        $nationality = filter_input(INPUT_POST, 'nationality', FILTER_SANITIZE_STRING);
        $marital_status = filter_input(INPUT_POST, 'marital_status', FILTER_SANITIZE_STRING);
        $id_passport_number = filter_input(INPUT_POST, 'id_passport_number', FILTER_SANITIZE_STRING);
        $id_expiry_date = filter_input(INPUT_POST, 'id_expiry_date', FILTER_SANITIZE_STRING);
        $national_tax_id = filter_input(INPUT_POST, 'national_tax_id', FILTER_SANITIZE_STRING);
        $social_security_number = filter_input(INPUT_POST, 'social_security_number', FILTER_SANITIZE_STRING);
        $work_permit_details = filter_input(INPUT_POST, 'work_permit_details', FILTER_SANITIZE_STRING);
        $current_address = filter_input(INPUT_POST, 'current_address', FILTER_SANITIZE_STRING);
        $permanent_address = filter_input(INPUT_POST, 'permanent_address', FILTER_SANITIZE_STRING);
        $phone_number = filter_input(INPUT_POST, 'phone_number', FILTER_SANITIZE_STRING);
        $personal_email = filter_input(INPUT_POST, 'personal_email', FILTER_SANITIZE_EMAIL);
        $emergency_contact_name = filter_input(INPUT_POST, 'emergency_contact_name', FILTER_SANITIZE_STRING);
        $emergency_contact_relationship = filter_input(INPUT_POST, 'emergency_contact_relationship', FILTER_SANITIZE_STRING);
        $emergency_contact_phone = filter_input(INPUT_POST, 'emergency_contact_phone', FILTER_SANITIZE_STRING);
        $employee_id = filter_input(INPUT_POST, 'employee_id', FILTER_SANITIZE_STRING);
        $job_title = filter_input(INPUT_POST, 'job_title', FILTER_SANITIZE_STRING);
        $department = filter_input(INPUT_POST, 'department', FILTER_SANITIZE_STRING);
        $manager_supervisor = filter_input(INPUT_POST, 'manager_supervisor', FILTER_SANITIZE_STRING);
        $employment_type = filter_input(INPUT_POST, 'employment_type', FILTER_SANITIZE_STRING);
        $start_date = filter_input(INPUT_POST, 'start_date', FILTER_SANITIZE_STRING);
        $salary = filter_input(INPUT_POST, 'salary', FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
        $pay_frequency = filter_input(INPUT_POST, 'pay_frequency', FILTER_SANITIZE_STRING);
        $allowances = filter_input(INPUT_POST, 'allowances', FILTER_SANITIZE_STRING);
        $bank_name = filter_input(INPUT_POST, 'bank_name', FILTER_SANITIZE_STRING);
        $bank_account_number = filter_input(INPUT_POST, 'bank_account_number', FILTER_SANITIZE_STRING);
        $account_holder_name = filter_input(INPUT_POST, 'account_holder_name', FILTER_SANITIZE_STRING);
        $highest_education = filter_input(INPUT_POST, 'highest_education', FILTER_SANITIZE_STRING);
        $professional_certifications = filter_input(INPUT_POST, 'professional_certifications', FILTER_SANITIZE_STRING);
        $skills = filter_input(INPUT_POST, 'skills', FILTER_SANITIZE_STRING);
        $existing_photo = filter_input(INPUT_POST, 'existing_photo', FILTER_SANITIZE_STRING);

        $photo_path = $existing_photo; // Start with the existing photo path

        // Handle new photo upload
        if (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] == UPLOAD_ERR_OK) {
            $target_dir = "uploads/";
            if (!is_dir($target_dir)) {
                mkdir($target_dir, 0777, true);
            }
            $imageFileType = strtolower(pathinfo($_FILES["profile_photo"]["name"], PATHINFO_EXTENSION));
            $unique_name = uniqid() . "." . $imageFileType;
            $target_file = $target_dir . $unique_name;

            $check = getimagesize($_FILES["profile_photo"]["tmp_name"]);
            if ($check !== false) {
                if (move_uploaded_file($_FILES["profile_photo"]["tmp_name"], $target_file)) {
                    $photo_path = $target_file;
                    // Optional: Delete the old photo file to save space
                    if ($existing_photo && file_exists($existing_photo)) {
                        unlink($existing_photo);
                    }
                } else {
                    $error_message = "Sorry, there was an error uploading your new file.";
                }
            } else {
                $error_message = "New file is not an image.";
            }
        }

        if (empty($error_message) && $employee_id_to_edit) {
            // SQL query to update the employee record
            $sql_update = "UPDATE employees SET
                           full_name = :full_name, date_of_birth = :date_of_birth, gender = :gender,
                           nationality = :nationality, marital_status = :marital_status,
                           id_passport_number = :id_passport_number, id_expiry_date = :id_expiry_date,
                           national_tax_id = :national_tax_id, social_security_number = :social_security_number,
                           work_permit_details = :work_permit_details, current_address = :current_address,
                           permanent_address = :permanent_address, phone_number = :phone_number,
                           personal_email = :personal_email, emergency_contact_name = :emergency_contact_name,
                           emergency_contact_relationship = :emergency_contact_relationship,
                           emergency_contact_phone = :emergency_contact_phone, employee_id = :employee_id,
                           job_title = :job_title, department = :department,
                           manager_supervisor = :manager_supervisor, employment_type = :employment_type,
                           start_date = :start_date, salary = :salary, pay_frequency = :pay_frequency,
                           allowances = :allowances, bank_name = :bank_name, bank_account_number = :bank_account_number,
                           account_holder_name = :account_holder_name, highest_education = :highest_education,
                           professional_certifications = :professional_certifications, skills = :skills,
                           profile_photo = :profile_photo
                           WHERE id = :id";

            $stmt_update = $conn->prepare($sql_update);
            $stmt_update->bindParam(':full_name', $full_name);
            $stmt_update->bindParam(':date_of_birth', $date_of_birth);
            $stmt_update->bindParam(':gender', $gender);
            $stmt_update->bindParam(':nationality', $nationality);
            $stmt_update->bindParam(':marital_status', $marital_status);
            $stmt_update->bindParam(':id_passport_number', $id_passport_number);
            $stmt_update->bindParam(':id_expiry_date', $id_expiry_date);
            $stmt_update->bindParam(':national_tax_id', $national_tax_id);
            $stmt_update->bindParam(':social_security_number', $social_security_number);
            $stmt_update->bindParam(':work_permit_details', $work_permit_details);
            $stmt_update->bindParam(':current_address', $current_address);
            $stmt_update->bindParam(':permanent_address', $permanent_address);
            $stmt_update->bindParam(':phone_number', $phone_number);
            $stmt_update->bindParam(':personal_email', $personal_email);
            $stmt_update->bindParam(':emergency_contact_name', $emergency_contact_name);
            $stmt_update->bindParam(':emergency_contact_relationship', $emergency_contact_relationship);
            $stmt_update->bindParam(':emergency_contact_phone', $emergency_contact_phone);
            $stmt_update->bindParam(':employee_id', $employee_id);
            $stmt_update->bindParam(':job_title', $job_title);
            $stmt_update->bindParam(':department', $department);
            $stmt_update->bindParam(':manager_supervisor', $manager_supervisor);
            $stmt_update->bindParam(':employment_type', $employment_type);
            $stmt_update->bindParam(':start_date', $start_date);
            $stmt_update->bindParam(':salary', $salary);
            $stmt_update->bindParam(':pay_frequency', $pay_frequency);
            $stmt_update->bindParam(':allowances', $allowances);
            $stmt_update->bindParam(':bank_name', $bank_name);
            $stmt_update->bindParam(':bank_account_number', $bank_account_number);
            $stmt_update->bindParam(':account_holder_name', $account_holder_name);
            $stmt_update->bindParam(':highest_education', $highest_education);
            $stmt_update->bindParam(':professional_certifications', $professional_certifications);
            $stmt_update->bindParam(':skills', $skills);
            $stmt_update->bindParam(':profile_photo', $photo_path);
            $stmt_update->bindParam(':id', $employee_id_to_edit);

            if ($stmt_update->execute()) {
                $success_message = "Employee details updated successfully! ✅";
            } else {
                $error_message = "Error updating employee details.";
            }
        }
    }

    // --- Step 2: Retrieve the employee's current data ---
    // This happens on initial load (GET) and after a successful update (POST)
    if (isset($_GET['id']) || isset($_POST['id'])) {
        $id_from_url = isset($_GET['id']) ? filter_input(INPUT_GET, 'id', FILTER_SANITIZE_NUMBER_INT) : filter_input(INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT);

        $sql_select = "SELECT * FROM employees WHERE id = :id";
        $stmt_select = $conn->prepare($sql_select);
        $stmt_select->bindParam(':id', $id_from_url);
        $stmt_select->execute();
        $employee = $stmt_select->fetch(PDO::FETCH_ASSOC);

        if (!$employee) {
            $error_message = "Employee not found.";
        }
    } else {
        $error_message = "No employee ID provided.";
    }

} catch (PDOException $e) {
    $error_message = "Database error: " . $e->getMessage();
} finally {
    $conn = null;
}

// Data for sidebar
$sidebarItems = [
    ["id" => "dashboard", "label" => "Dashboard", "icon" => "📊"],
    ["id" => "human_resource", "label" => "Human Resources", "icon" => "👨‍💼"],
    ["id" => "chart_of_accounts", "label" => "Chart of Accounts", "icon" => "🧮"],
    ["id" => "general-ledger", "label" => "General Ledger", "icon" => "📄"],
    ["id" => "accounts-receivable", "label" => "Accounts Receivable", "icon" => "📈"],
    ["id" => "accounts-payable", "label" => "Accounts Payable", "icon" => "🧾"],
    ["id" => "banking", "label" => "Banking", "icon" => "🏦"],
    ["id" => "customers", "label" => "Customers", "icon" => "👥"],
    ["id" => "vendors", "label" => "Vendors", "icon" => "🏢"],
    ["id" => "reports", "label" => "Reports", "icon" => "📉"],
    ["id" => "settings", "label" => "Settings", "icon" => "⚙"]
];

// Set the active section
$activeSection = 'human_resource';
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Edit Employee - AccuFlow</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap');

        body {
            font-family: 'Poppins', sans-serif;
        }
    </style>
</head>

<body class="flex bg-gray-100">

    <div class="w-64 bg-white border-r border-gray-200 h-screen flex flex-col">
        <div class="p-6 border-b border-gray-200">
            <h1 class="text-xl font-bold">AccuFlow</h1>
            <p class="text-sm text-gray-500">Accounting System</p>
        </div>
        <nav class="flex-1 p-4">
            <ul class="space-y-2">
                <?php foreach ($sidebarItems as $item): ?>
                    <li>
                        <a href="<?= $item['id'] ?>.php"
                            class="w-full flex items-center gap-3 px-3 py-2 rounded-lg transition-colors
                                   <?= $activeSection === $item['id'] ? 'bg-blue-100 text-blue-700' : 'text-gray-800 hover:bg-gray-100' ?>">
                            <span>
                                <?= $item['icon'] ?>
                            </span>
                            <span class="text-sm font-medium">
                                <?= $item['label'] ?>
                            </span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>
        <div class="p-4 border-t border-gray-200 text-xs text-gray-500">
            <p>© 2024 AccuFlow</p>
            <p>Version 1.0.0</p>
        </div>
    </div>

    <div class="flex-1 flex flex-col">
        <div class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-6">
            <div class="flex items-center gap-4">
                <div class="relative">
                    <span class="absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400">🔍</span>
                    <input type="text" placeholder="Search..."
                        class="pl-10 w-96 border border-gray-300 rounded-lg text-sm py-2" />
                </div>
            </div>
            <div class="flex items-center gap-4">
                <button class="relative border border-gray-300 rounded-lg p-2 hover:bg-gray-100">
                    🔔
                    <span
                        class="absolute -top-1 -right-1 bg-red-500 text-white h-5 w-5 rounded-full text-xs flex items-center justify-center">3</span>
                </button>
                <div class="relative">
                    <button onclick="toggleProfileMenu()"
                        class="flex items-center gap-2 border border-gray-300 px-3 py-2 rounded-lg hover:bg-gray-100">
                        👤 <span class="text-sm font-medium">John Doe</span>
                    </button>
                    <div id="profileMenu"
                        class="hidden absolute right-0 mt-2 w-48 bg-white border border-gray-200 rounded-lg shadow-lg z-10">
                        <div class="px-4 py-2 text-xs text-gray-500">My Account</div>
                        <hr>
                        <a href="#" class="flex items-center px-4 py-2 text-sm hover:bg-gray-100">👤 Profile</a>
                        <a href="logout.php" class="flex items-center px-4 py-2 text-sm hover:bg-gray-100">🚪 Log
                            out</a>
                    </div>
                </div>
            </div>
        </div>

        <main class="flex-1 overflow-y-auto p-6">
            <div class="p-6 bg-gray-100">
                <div class="flex justify-between items-center mb-6">
                    <div>
                        <h1 class="text-3xl font-bold">Edit Employee Details</h1>
                        <p class="text-gray-500">Modify the form below to update the employee's record.</p>
                    </div>
                    <a href="employees.php"
                        class="bg-gray-200 text-gray-800 px-4 py-2 rounded-lg shadow hover:bg-gray-300 transition-colors">
                        ← Back to Employees
                    </a>
                </div>

                <?php if ($success_message): ?>
                    <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative mb-4"
                        role="alert">
                        <span class="block sm:inline">
                            <?= htmlspecialchars($success_message) ?>
                        </span>
                    </div>
                <?php endif; ?>

                <?php if ($error_message): ?>
                    <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative mb-4" role="alert">
                        <span class="block sm:inline">
                            <?= htmlspecialchars($error_message) ?>
                        </span>
                    </div>
                <?php endif; ?>

                <?php if ($employee): ?>
                    <div class="bg-white rounded-lg shadow p-8">
                        <form action="edit_employee.php" method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="id" value="<?= htmlspecialchars($employee['id']) ?>">

                            <div class="border-b border-gray-200 pb-6 mb-6">
                                <h2 class="text-xl font-semibold text-gray-900 mb-4">Personal Information</h2>
                                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                                    <div class="md:col-span-2">
                                        <label class="block text-sm font-medium text-gray-700">Current Photo</label>
                                        <?php if ($employee['profile_photo'] && file_exists($employee['profile_photo'])): ?>
                                            <img src="<?= htmlspecialchars($employee['profile_photo']) ?>" alt="Profile Photo"
                                                class="mt-2 h-24 w-24 rounded-full object-cover">
                                        <?php else: ?>
                                            <span class="mt-2 text-gray-400">No photo uploaded.</span>
                                        <?php endif; ?>
                                        <input type="hidden" name="existing_photo"
                                            value="<?= htmlspecialchars($employee['profile_photo'] ?? '') ?>">
                                    </div>
                                    <div class="col-span-1 md:col-span-2 lg:col-span-1">
                                        <label for="profile_photo" class="block text-sm font-medium text-gray-700">Change
                                            Photo</label>
                                        <input type="file" name="profile_photo" id="profile_photo"
                                            class="mt-1 block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100">
                                    </div>

                                    <div>
                                        <label for="full_name" class="block text-sm font-medium text-gray-700">Full
                                            Name</label>
                                        <input type="text" name="full_name" id="full_name"
                                            value="<?= htmlspecialchars($employee['full_name'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                    <div>
                                        <label for="date_of_birth" class="block text-sm font-medium text-gray-700">Date of
                                            Birth</label>
                                        <input type="date" name="date_of_birth" id="date_of_birth"
                                            value="<?= htmlspecialchars($employee['date_of_birth'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                    <div>
                                        <label for="gender" class="block text-sm font-medium text-gray-700">Gender</label>
                                        <select name="gender" id="gender"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                            <option value="">Select Gender</option>
                                            <option value="male" <?= ($employee['gender'] ?? '') == 'male' ? 'selected' : '' ?>>Male</option>
                                            <option value="female" <?= ($employee['gender'] ?? '') == 'female' ? 'selected' : '' ?>>Female</option>
                                            <option value="other" <?= ($employee['gender'] ?? '') == 'other' ? 'selected' : '' ?>>Other</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label for="nationality"
                                            class="block text-sm font-medium text-gray-700">Nationality</label>
                                        <input type="text" name="nationality" id="nationality"
                                            value="<?= htmlspecialchars($employee['nationality'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                    <div>
                                        <label for="marital_status" class="block text-sm font-medium text-gray-700">Marital
                                            Status</label>
                                        <select name="marital_status" id="marital_status"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                            <option value="">Select Status</option>
                                            <option value="single" <?= ($employee['marital_status'] ?? '') == 'single' ? 'selected' : '' ?>>Single</option>
                                            <option value="married" <?= ($employee['marital_status'] ?? '') == 'married' ? 'selected' : '' ?>>Married</option>
                                            <option value="divorced" <?= ($employee['marital_status'] ?? '') == 'divorced' ? 'selected' : '' ?>>Divorced</option>
                                            <option value="widowed" <?= ($employee['marital_status'] ?? '') == 'widowed' ? 'selected' : '' ?>>Widowed</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label for="id_passport_number" class="block text-sm font-medium text-gray-700">ID /
                                            Passport Number</label>
                                        <input type="text" name="id_passport_number" id="id_passport_number"
                                            value="<?= htmlspecialchars($employee['id_passport_number'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                    <div>
                                        <label for="id_expiry_date" class="block text-sm font-medium text-gray-700">ID
                                            Expiry Date</label>
                                        <input type="date" name="id_expiry_date" id="id_expiry_date"
                                            value="<?= htmlspecialchars($employee['id_expiry_date'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                    <div>
                                        <label for="national_tax_id"
                                            class="block text-sm font-medium text-gray-700">National Tax ID (TIN)</label>
                                        <input type="text" name="national_tax_id" id="national_tax_id"
                                            value="<?= htmlspecialchars($employee['national_tax_id'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                    <div>
                                        <label for="social_security_number"
                                            class="block text-sm font-medium text-gray-700">Social Security / Pension
                                            No.</label>
                                        <input type="text" name="social_security_number" id="social_security_number"
                                            value="<?= htmlspecialchars($employee['social_security_number'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                    <div>
                                        <label for="work_permit_details"
                                            class="block text-sm font-medium text-gray-700">Work Permit Details</label>
                                        <input type="text" name="work_permit_details" id="work_permit_details"
                                            value="<?= htmlspecialchars($employee['work_permit_details'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                </div>
                            </div>

                            <div class="border-b border-gray-200 pb-6 mb-6">
                                <h2 class="text-xl font-semibold text-gray-900 mb-4">Contact Details</h2>
                                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                                    <div class="col-span-1 md:col-span-2">
                                        <label for="current_address" class="block text-sm font-medium text-gray-700">Current
                                            Residential Address</label>
                                        <input type="text" name="current_address" id="current_address"
                                            value="<?= htmlspecialchars($employee['current_address'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                    <div class="col-span-1 md:col-span-2">
                                        <label for="permanent_address"
                                            class="block text-sm font-medium text-gray-700">Permanent Address (if
                                            different)</label>
                                        <input type="text" name="permanent_address" id="permanent_address"
                                            value="<?= htmlspecialchars($employee['permanent_address'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                    <div>
                                        <label for="phone_number" class="block text-sm font-medium text-gray-700">Phone
                                            Number(s)</label>
                                        <input type="tel" name="phone_number" id="phone_number"
                                            value="<?= htmlspecialchars($employee['phone_number'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                    <div>
                                        <label for="personal_email" class="block text-sm font-medium text-gray-700">Personal
                                            Email Address</label>
                                        <input type="email" name="personal_email" id="personal_email"
                                            value="<?= htmlspecialchars($employee['personal_email'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                    <div>
                                        <label for="emergency_contact_name"
                                            class="block text-sm font-medium text-gray-700">Emergency Contact Name</label>
                                        <input type="text" name="emergency_contact_name" id="emergency_contact_name"
                                            value="<?= htmlspecialchars($employee['emergency_contact_name'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                    <div>
                                        <label for="emergency_contact_relationship"
                                            class="block text-sm font-medium text-gray-700">Emergency Contact
                                            Relationship</label>
                                        <input type="text" name="emergency_contact_relationship"
                                            id="emergency_contact_relationship"
                                            value="<?= htmlspecialchars($employee['emergency_contact_relationship'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                    <div>
                                        <label for="emergency_contact_phone"
                                            class="block text-sm font-medium text-gray-700">Emergency Contact Phone</label>
                                        <input type="tel" name="emergency_contact_phone" id="emergency_contact_phone"
                                            value="<?= htmlspecialchars($employee['emergency_contact_phone'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                </div>
                            </div>

                            <div class="border-b border-gray-200 pb-6 mb-6">
                                <h2 class="text-xl font-semibold text-gray-900 mb-4">Employment Details</h2>
                                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                                    <div>
                                        <label for="employee_id" class="block text-sm font-medium text-gray-700">Employee
                                            ID</label>
                                        <input type="text" name="employee_id" id="employee_id"
                                            value="<?= htmlspecialchars($employee['employee_id'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                    <div>
                                        <label for="job_title" class="block text-sm font-medium text-gray-700">Job Title /
                                            Position</label>
                                        <input type="text" name="job_title" id="job_title"
                                            value="<?= htmlspecialchars($employee['job_title'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                    <div>
                                        <label for="department"
                                            class="block text-sm font-medium text-gray-700">Department</label>
                                        <input type="text" name="department" id="department"
                                            value="<?= htmlspecialchars($employee['department'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                    <div>
                                        <label for="manager_supervisor"
                                            class="block text-sm font-medium text-gray-700">Manager / Supervisor</label>
                                        <input type="text" name="manager_supervisor" id="manager_supervisor"
                                            value="<?= htmlspecialchars($employee['manager_supervisor'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                    <div>
                                        <label for="employment_type"
                                            class="block text-sm font-medium text-gray-700">Employment Type</label>
                                        <select name="employment_type" id="employment_type"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                            <option value="">Select Type</option>
                                            <option value="full-time" <?= ($employee['employment_type'] ?? '') == 'full-time' ? 'selected' : '' ?>>Full-Time</option>
                                            <option value="part-time" <?= ($employee['employment_type'] ?? '') == 'part-time' ? 'selected' : '' ?>>Part-Time</option>
                                            <option value="contract" <?= ($employee['employment_type'] ?? '') == 'contract' ? 'selected' : '' ?>>Contract</option>
                                            <option value="temporary" <?= ($employee['employment_type'] ?? '') == 'temporary' ? 'selected' : '' ?>>Temporary</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label for="start_date" class="block text-sm font-medium text-gray-700">Start
                                            Date</label>
                                        <input type="date" name="start_date" id="start_date"
                                            value="<?= htmlspecialchars($employee['start_date'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                </div>
                            </div>

                            <div class="border-b border-gray-200 pb-6 mb-6">
                                <h2 class="text-xl font-semibold text-gray-900 mb-4">Compensation & Benefits</h2>
                                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                                    <div>
                                        <label for="salary" class="block text-sm font-medium text-gray-700">Salary (Basic
                                            Pay)</label>
                                        <input type="number" name="salary" id="salary"
                                            value="<?= htmlspecialchars($employee['salary'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                    <div>
                                        <label for="pay_frequency" class="block text-sm font-medium text-gray-700">Pay
                                            Frequency</label>
                                        <select name="pay_frequency" id="pay_frequency"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                            <option value="">Select Frequency</option>
                                            <option value="monthly" <?= ($employee['pay_frequency'] ?? '') == 'monthly' ? 'selected' : '' ?>>Monthly</option>
                                            <option value="biweekly" <?= ($employee['pay_frequency'] ?? '') == 'biweekly' ? 'selected' : '' ?>>Biweekly</option>
                                            <option value="weekly" <?= ($employee['pay_frequency'] ?? '') == 'weekly' ? 'selected' : '' ?>>Weekly</option>
                                        </select>
                                    </div>
                                    <div class="col-span-1 md:col-span-2">
                                        <label for="allowances" class="block text-sm font-medium text-gray-700">Allowances
                                            (Housing, Transport, etc.)</label>
                                        <input type="text" name="allowances" id="allowances"
                                            value="<?= htmlspecialchars($employee['allowances'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                </div>
                            </div>

                            <div class="border-b border-gray-200 pb-6 mb-6">
                                <h2 class="text-xl font-semibold text-gray-900 mb-4">Payroll & Banking Details</h2>
                                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                                    <div>
                                        <label for="bank_name" class="block text-sm font-medium text-gray-700">Bank
                                            Name</label>
                                        <input type="text" name="bank_name" id="bank_name"
                                            value="<?= htmlspecialchars($employee['bank_name'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                    <div>
                                        <label for="bank_account_number"
                                            class="block text-sm font-medium text-gray-700">Bank Account Number /
                                            IBAN</label>
                                        <input type="text" name="bank_account_number" id="bank_account_number"
                                            value="<?= htmlspecialchars($employee['bank_account_number'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                    <div>
                                        <label for="account_holder_name"
                                            class="block text-sm font-medium text-gray-700">Account Holder Name</label>
                                        <input type="text" name="account_holder_name" id="account_holder_name"
                                            value="<?= htmlspecialchars($employee['account_holder_name'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                </div>
                            </div>

                            <div class="pb-6 mb-6">
                                <h2 class="text-xl font-semibold text-gray-900 mb-4">Education & Qualifications</h2>
                                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                                    <div>
                                        <label for="highest_education"
                                            class="block text-sm font-medium text-gray-700">Highest Education Level</label>
                                        <input type="text" name="highest_education" id="highest_education"
                                            value="<?= htmlspecialchars($employee['highest_education'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                    <div>
                                        <label for="professional_certifications"
                                            class="block text-sm font-medium text-gray-700">Professional
                                            Certifications</label>
                                        <input type="text" name="professional_certifications"
                                            id="professional_certifications"
                                            value="<?= htmlspecialchars($employee['professional_certifications'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                    <div>
                                        <label for="skills" class="block text-sm font-medium text-gray-700">Skills</label>
                                        <input type="text" name="skills" id="skills"
                                            value="<?= htmlspecialchars($employee['skills'] ?? '') ?>"
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm">
                                    </div>
                                </div>
                            </div>

                            <div class="flex justify-end mt-8">
                                <button type="submit"
                                    class="bg-blue-600 text-white px-6 py-3 rounded-lg shadow hover:bg-blue-700 transition-colors">
                                    Save Changes
                                </button>
                            </div>
                        </form>
                    </div>
                <?php else: ?>
                    <div class="bg-white rounded-lg shadow p-8 text-center">
                        <p class="text-lg text-red-600 font-medium">
                            <?= htmlspecialchars($error_message) ?>
                        </p>
                        <a href="employees.php" class="mt-4 inline-block text-blue-500 hover:text-blue-700">← Return to
                            Employee List</a>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <script>
        function toggleProfileMenu() {
            const profileMenu = document.getElementById('profileMenu');
            profileMenu.classList.toggle('hidden');
        }
    </script>
</body>

</html>