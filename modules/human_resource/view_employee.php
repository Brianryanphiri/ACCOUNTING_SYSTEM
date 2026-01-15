<?php
// Start the session to access session variables
session_start();

// Check if the user is not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit;
}

$user_id = $_SESSION['user_id'];
$user_role = isset($_SESSION['user_role']) ? $_SESSION['user_role'] : 'guest';

// --- Company Details ---
$company_name = "AccuFlow";
$company_address = "123 Business Lane, Suite 400, Accounting City, USA 12345";

// --- Database Connection and Data Retrieval ---
$employee = null;
$error_message = '';

if (!isset($_GET['id']) || empty($_GET['id'])) {
    $error_message = "No employee ID provided.";
} else {
    // Correctly get the ID from the URL
    $id_from_url = filter_input(INPUT_GET, 'id', FILTER_SANITIZE_NUMBER_INT);

    $servername = "localhost";
    $username = "root";
    $password = "";
    $dbname = "accounting_system";

    try {
        $conn = new PDO("mysql:host=$servername;dbname=$dbname", $username, $password);
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $sql = "SELECT 
                    id, 
                    employee_id, 
                    full_name, 
                    date_of_birth, 
                    gender, 
                    nationality, 
                    marital_status, 
                    id_passport_number, 
                    id_expiry_date,
                    national_tax_id, 
                    social_security_number, 
                    work_permit_details, 
                    profile_photo,
                    current_address, 
                    permanent_address, 
                    phone_number, 
                    personal_email, 
                    emergency_contact_name, 
                    emergency_contact_relationship, 
                    emergency_contact_phone,
                    job_title, 
                    department, 
                    manager_supervisor, 
                    employment_type, 
                    start_date,
                    salary, 
                    pay_frequency, 
                    allowances, 
                    bank_name, 
                    bank_account_number, 
                    account_holder_name,
                    highest_education, 
                    professional_certifications, 
                    skills
                FROM employees 
                WHERE id = :id";

        $stmt = $conn->prepare($sql);
        $stmt->bindParam(':id', $id_from_url, PDO::PARAM_INT);
        $stmt->execute();
        $employee = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$employee) {
            $error_message = "Employee not found with ID: " . htmlspecialchars($id_from_url);
        }

    } catch (PDOException $e) {
        $error_message = "Database error: " . $e->getMessage();
    } finally {
        $conn = null;
    }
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

$activeSection = 'human_resource';

// Updated displayField function to handle currency formatting and non-numeric values
function displayField($label, $value, $fullWidth = false)
{
    // Check if the value is for a currency field
    if ($label === "Salary (Basic Pay)" || $label === "Allowances") {
        // Check if the value is numeric before formatting it
        if (is_numeric($value)) {
            $formattedValue = "MWK " . number_format($value, 2, '.', ',');
        } else {
            // Display "Not provided" or the original non-numeric value
            $formattedValue = ($value !== null && $value !== '') ? htmlspecialchars($value) : "<span class='text-gray-400'>Not provided</span>";
        }
    } else {
        $formattedValue = ($value !== null && $value !== '') ? htmlspecialchars($value) : "<span class='text-gray-400'>Not provided</span>";
    }

    $class = $fullWidth ? "sm:col-span-2" : "";
    return "
        <div class='flex flex-col $class'>
            <dt class='text-sm font-medium text-gray-500'>$label</dt>
            <dd class='mt-1 text-md font-semibold text-gray-900'>$formattedValue</dd>
        </div>
    ";
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>View Employee - AccuFlow</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap');

        body {
            font-family: 'Poppins', sans-serif;
        }

        .bg-id-card {
            background-image: linear-gradient(135deg, #fefefe 0%, #fefefe 100%);
            position: relative;
            overflow: hidden;
        }

        .bg-id-card::before {
            content: '';
            position: absolute;
            top: -100px;
            right: -100px;
            width: 250px;
            height: 250px;
            background-color: #ef4444;
            transform: rotate(45deg);
            z-index: 10;
        }

        .bg-id-card::after {
            content: '';
            position: absolute;
            top: -50px;
            right: -50px;
            width: 150px;
            height: 150px;
            background-color: #b91c1c;
            transform: rotate(45deg);
            z-index: 10;
        }

        @media print {
            body {
                background: white;
            }

            #sidebar,
            #topbar,
            #buttons-container,
            #page-header,
            .no-print {
                display: none !important;
            }

            main {
                margin-left: 0 !important;
                margin-right: 0 !important;
            }

            .print-area {
                width: 100%;
                margin-top: 0;
                box-shadow: none;
            }
        }
    </style>
</head>

<body class="flex bg-gray-100">
    <div id="sidebar" class="w-64 bg-white border-r border-gray-200 h-screen flex flex-col no-print">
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
        <div id="topbar" class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-6 no-print">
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
            <div id="page-header" class="flex justify-between items-center mb-6 no-print">
                <div>
                    <h1 class="text-3xl font-bold">Employee Details</h1>
                    <p class="text-gray-500">Comprehensive information about the employee.</p>
                </div>
                <a href="employees.php"
                    class="bg-gray-400 text-white px-4 py-2 rounded-lg shadow hover:bg-gray-500 transition-colors">
                    ← Back to List
                </a>
            </div>

            <?php if ($error_message): ?>
                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative mb-4" role="alert">
                    <span class="block sm:inline">
                        <?= htmlspecialchars($error_message) ?>
                    </span>
                </div>
            <?php elseif ($employee): ?>
                <div class="print-area bg-white rounded-lg shadow p-8">
                    <div class="flex items-center space-x-6 mb-8 pb-8 border-b border-gray-200">
                        <div
                            class="w-24 h-24 bg-gray-300 rounded-full overflow-hidden flex items-center justify-center text-5xl text-gray-500">
                            <?php if (!empty($employee['profile_photo'])): ?>
                                <img src="<?= htmlspecialchars($employee['profile_photo']) ?>" alt="Employee Photo"
                                    class="object-cover w-full h-full">
                            <?php else: ?>
                                👤
                            <?php endif; ?>
                        </div>
                        <div>
                            <h2 class="text-3xl font-bold text-gray-900">
                                <?= htmlspecialchars($employee['full_name']) ?>
                            </h2>
                            <p class="text-lg text-gray-500">
                                <?= htmlspecialchars($employee['job_title']) ?>
                            </p>
                            <p class="text-sm text-gray-400 mt-1">ID:
                                <?= htmlspecialchars($employee['employee_id']) ?>
                            </p>
                        </div>
                    </div>

                    <div class="space-y-10">
                        <div class="border-b pb-6">
                            <h3 class="text-xl font-bold text-gray-800 border-b-2 border-gray-300 inline-block pb-1 mb-4">
                                PERSONAL INFORMATION</h3>
                            <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-12 gap-y-6">
                                <?= displayField("Date of Birth", $employee['date_of_birth']); ?>
                                <?= displayField("Gender", $employee['gender']); ?>
                                <?= displayField("Nationality", $employee['nationality']); ?>
                                <?= displayField("Marital Status", $employee['marital_status']); ?>
                                <?= displayField("ID / Passport No.", $employee['id_passport_number']); ?>
                                <?= displayField("ID Expiry Date", $employee['id_expiry_date']); ?>
                                <?= displayField("National Tax ID (TIN)", $employee['national_tax_id']); ?>
                                <?= displayField("Social Security No.", $employee['social_security_number']); ?>
                                <?= displayField("Work Permit Details", $employee['work_permit_details']); ?>
                            </dl>
                        </div>

                        <div class="border-b pb-6">
                            <h3 class="text-xl font-bold text-gray-800 border-b-2 border-gray-300 inline-block pb-1 mb-4">
                                CONTACT INFORMATION</h3>
                            <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-12 gap-y-6">
                                <?= displayField("Current Address", $employee['current_address'], true); ?>
                                <?= displayField("Permanent Address", $employee['permanent_address'], true); ?>
                                <?= displayField("Phone Number(s)", $employee['phone_number']); ?>
                                <?= displayField("Personal Email", $employee['personal_email']); ?>
                                <?= displayField("Emergency Contact", $employee['emergency_contact_name']); ?>
                                <?= displayField("Relationship", $employee['emergency_contact_relationship']); ?>
                                <?= displayField("Emergency Phone", $employee['emergency_contact_phone']); ?>
                            </dl>
                        </div>

                        <div class="border-b pb-6">
                            <h3 class="text-xl font-bold text-gray-800 border-b-2 border-gray-300 inline-block pb-1 mb-4">
                                EMPLOYMENT DETAILS</h3>
                            <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-12 gap-y-6">
                                <?= displayField("Job Title", $employee['job_title']); ?>
                                <?= displayField("Department", $employee['department']); ?>
                                <?= displayField("Manager / Supervisor", $employee['manager_supervisor']); ?>
                                <?= displayField("Employment Type", $employee['employment_type']); ?>
                                <?= displayField("Start Date", $employee['start_date']); ?>
                            </dl>
                        </div>

                        <div class="border-b pb-6">
                            <h3 class="text-xl font-bold text-gray-800 border-b-2 border-gray-300 inline-block pb-1 mb-4">
                                COMPENSATION & BENEFITS</h3>
                            <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-12 gap-y-6">
                                <?= displayField("Salary (Basic Pay)", $employee['salary']); ?>
                                <?= displayField("Pay Frequency", $employee['pay_frequency']); ?>
                                <?= displayField("Allowances", $employee['allowances']); ?>
                            </dl>
                        </div>

                        <div class="border-b pb-6">
                            <h3 class="text-xl font-bold text-gray-800 border-b-2 border-gray-300 inline-block pb-1 mb-4">
                                PAYROLL & BANKING DETAILS</h3>
                            <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-12 gap-y-6">
                                <?= displayField("Bank Name", $employee['bank_name']); ?>
                                <?= displayField("Account Number", $employee['bank_account_number']); ?>
                                <?= displayField("Account Holder Name", $employee['account_holder_name']); ?>
                            </dl>
                        </div>

                        <div>
                            <h3 class="text-xl font-bold text-gray-800 border-b-2 border-gray-300 inline-block pb-1 mb-4">
                                EDUCATION & CERTIFICATIONS</h3>
                            <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-12 gap-y-6">
                                <?= displayField("Highest Education Level", $employee['highest_education']); ?>
                                <?= displayField("Professional Certifications", $employee['professional_certifications']); ?>
                                <?= displayField("Skills", $employee['skills']); ?>
                            </dl>
                        </div>
                    </div>
                </div>

                <div id="buttons-container" class="mt-8 flex justify-end gap-3 no-print">
                    <a href="auth_letter.php?id=<?= $employee['id'] ?>"
                        class="bg-yellow-600 text-white px-6 py-3 rounded-lg shadow-md hover:bg-yellow-700 transition-colors font-medium flex items-center">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 mr-2" viewBox="0 0 20 20"
                            fill="currentColor">
                            <path fill-rule="evenodd"
                                d="M4 4a2 2 0 012-2h8a2 2 0 012 2v12a2 2 0 01-2 2H6a2 2 0 01-2-2V4zm2 2a1 1 0 000 2h8a1 1 0 000-2H6zm0 4a1 1 0 000 2h8a1 1 0 000-2H6z"
                                clip-rule="evenodd" />
                        </svg>
                        Authorization Letter
                    </a>
                    <button onclick="window.print()"
                        class="bg-blue-600 text-white px-6 py-3 rounded-lg shadow-md hover:bg-blue-700 transition-colors font-medium flex items-center">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 mr-2" viewBox="0 0 20 20"
                            fill="currentColor">
                            <path fill-rule="evenodd"
                                d="M5 4v3h4v-3H5zm7 0v3h4v-3h-4zM5 9v2h4V9H5zm7 0v2h4V9h-4zM5 14v2h4v-2H5zm7 0v2h4v-2h-4z"
                                clip-rule="evenodd" />
                            <path
                                d="M18 10a2 2 0 00-2-2h-3V4a2 2 0 00-2-2H7a2 2 0 00-2 2v4H2a2 2 0 00-2 2v6a2 2 0 002 2h16a2 2 0 002-2v-6zM8 12h4v4H8v-4z" />
                        </svg>
                        Print Employee Details
                    </button>
                    <a href="id_print.php?id=<?= $employee['id'] ?>"
                        class="bg-purple-600 text-white px-6 py-3 rounded-lg shadow-md hover:bg-purple-700 transition-colors font-medium flex items-center">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 mr-2" viewBox="0 0 20 20"
                            fill="currentColor">
                            <path d="M10 9a3 3 0 100-6 3 3 0 000 6zm-7 9a7 7 0 1114 0H3z" />
                        </svg>
                        Print ID Card
                    </a>
                    <a href="edit_employee.php?id=<?= $employee['id'] ?>"
                        class="bg-green-600 text-white px-6 py-3 rounded-lg shadow-md hover:bg-green-700 transition-colors font-medium flex items-center">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 mr-2" viewBox="0 0 20 20"
                            fill="currentColor">
                            <path
                                d="M13.586 3.586a2 2 0 112.828 2.828l-.793.793-2.828-2.828.793-.793zm-8.834 1.17a1 1 0 00-.707.293L2.83 7.05a1 1 0 00-.293.707V16a2 2 0 002 2h9.172a1 1 0 00.707-.293l2.828-2.828a1 1 0 00.293-.707V6.942a1 1 0 00-.293-.707L13.84 3.707a1 1 0 00-.707-.293H5.757zm-1.414 7.072l.707-.707 6.364 6.364-.707.707-6.364-6.364z" />
                        </svg>
                        Edit Employee
                    </a>
                </div>
            <?php endif; ?>
        </main>
    </div>

    <script>
        function toggleProfileMenu() {
            const menu = document.getElementById('profileMenu');
            menu.classList.toggle('hidden');
        }
    </script>
</body>

</html>