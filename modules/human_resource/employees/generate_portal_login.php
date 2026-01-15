<?php
session_start();
require_once '../../../includes/db_connect.php';

$employee_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Fetch employee data
$stmt = $conn->prepare("SELECT * FROM employees WHERE id = ?");
$stmt->bind_param("i", $employee_id);
$stmt->execute();
$result = $stmt->get_result();
$employee = $result->fetch_assoc();

if (!$employee) {
    header("Location: employees.php");
    exit;
}

// Generate random password
$password = bin2hex(random_bytes(4)); // 8 character password
$hashed_password = password_hash($password, PASSWORD_DEFAULT);

// Update employee record with portal credentials
$stmt = $conn->prepare("UPDATE employees SET portal_password = ?, portal_access = 1 WHERE id = ?");
$stmt->bind_param("si", $hashed_password, $employee_id);
$stmt->execute();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Portal Login Generated</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
</head>
<body class="p-8">
    <div class="max-w-2xl mx-auto">
        <div class="bg-green-50 border border-green-200 rounded-xl p-6 mb-6">
            <div class="flex items-center">
                <i class="fas fa-check-circle text-green-600 text-3xl mr-4"></i>
                <div>
                    <h2 class="text-xl font-bold text-green-800">Portal Login Generated Successfully!</h2>
                    <p class="text-green-700">Login credentials have been created for <?= $employee['first_name'] . ' ' . $employee['last_name'] ?></p>
                </div>
            </div>
        </div>
        
        <div class="bg-gray-50 p-6 rounded-lg mb-6">
            <h3 class="text-lg font-semibold mb-4">Portal Login Details</h3>
            <div class="space-y-3">
                <div class="flex">
                    <span class="font-medium w-32">Username:</span>
                    <span class="font-mono"><?= $employee['work_email'] ?></span>
                </div>
                <div class="flex">
                    <span class="font-medium w-32">Temporary Password:</span>
                    <span class="font-mono bg-yellow-100 px-2 py-1 rounded"><?= $password ?></span>
                </div>
                <div class="flex">
                    <span class="font-medium w-32">Portal URL:</span>
                    <span class="font-mono">https://portal.company.com/login</span>
                </div>
            </div>
        </div>
        
        <div class="flex gap-3">
            <button onclick="window.print()" class="px-4 py-2 border border-gray-300 rounded hover:bg-gray-50">
                <i class="fas fa-print mr-2"></i> Print Details
            </button>
            <button onclick="copyCredentials()" class="px-4 py-2 bg-blue-600 text-white rounded hover:bg-blue-700">
                <i class="fas fa-copy mr-2"></i> Copy to Clipboard
            </button>
            <a href="mailto:<?= $employee['work_email'] ?>?subject=Employee Portal Login&body=Your portal login details:%0D%0AUsername: <?= $employee['work_email'] ?>%0D%0ATemporary Password: <?= $password ?>%0D%0APortal URL: https://portal.company.com/login" 
               class="px-4 py-2 bg-green-600 text-white rounded hover:bg-green-700">
                <i class="fas fa-envelope mr-2"></i> Email Employee
            </a>
            <a href="view_employee.php?id=<?= $employee_id ?>" class="px-4 py-2 border border-gray-300 rounded hover:bg-gray-50">
                Back to Profile
            </a>
        </div>
    </div>
    
    <script>
        function copyCredentials() {
            const text = `Username: <?= $employee['work_email'] ?>\nTemporary Password: <?= $password ?>\nPortal URL: https://portal.company.com/login`;
            navigator.clipboard.writeText(text);
            alert('Credentials copied to clipboard!');
        }
    </script>
</body>
</html>