<?php
session_start();
require_once '../../../includes/db_connect.php';

$employee_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $document_type = $_POST['document_type'];
    $description = $_POST['description'];

    // Handle file upload
    if (isset($_FILES['document_file'])) {
        $upload_dir = '../../../uploads/documents/';
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }

        $file_name = time() . '_' . basename($_FILES['document_file']['name']);
        $target_file = $upload_dir . $file_name;

        if (move_uploaded_file($_FILES['document_file']['tmp_name'], $target_file)) {
            $stmt = $conn->prepare("INSERT INTO employee_documents (employee_id, document_type, file_name, description) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("isss", $employee_id, $document_type, $file_name, $description);
            $stmt->execute();

            $_SESSION['success'] = "Document uploaded successfully!";
            header("Location: view_employee.php?id=$employee_id");
            exit;
        }
    }
}

// Fetch employee name
$stmt = $conn->prepare("SELECT first_name, last_name FROM employees WHERE id = ?");
$stmt->bind_param("i", $employee_id);
$stmt->execute();
$result = $stmt->get_result();
$employee = $result->fetch_assoc();
?>
<!DOCTYPE html>
<html>

<head>
    <title>Upload Document</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
</head>

<body class="p-8">
    <div class="max-w-2xl mx-auto">
        <h1 class="text-2xl font-bold mb-6">Upload Document for
            <?= $employee['first_name'] . ' ' . $employee['last_name'] ?>
        </h1>

        <form method="POST" enctype="multipart/form-data" class="space-y-6">
            <div>
                <label class="block text-sm font-medium text-gray-700">Document Type</label>
                <select name="document_type" required class="mt-1 block w-full border border-gray-300 rounded-md p-2">
                    <option value="">Select Type</option>
                    <option value="contract">Employment Contract</option>
                    <option value="id">ID Copy</option>
                    <option value="certificate">Certificate</option>
                    <option value="cv">CV/Resume</option>
                    <option value="appointment">Appointment Letter</option>
                    <option value="noc">NOC</option>
                    <option value="other">Other</option>
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">Description</label>
                <textarea name="description" rows="3"
                    class="mt-1 block w-full border border-gray-300 rounded-md p-2"></textarea>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">Document File</label>
                <input type="file" name="document_file" required accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                    class="mt-1 block w-full">
                <p class="text-sm text-gray-500">PDF, JPG, PNG, DOC formats accepted</p>
            </div>

            <div class="flex gap-3">
                <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded hover:bg-blue-700">
                    Upload Document
                </button>
                <a href="view_employee.php?id=<?= $employee_id ?>"
                    class="px-4 py-2 border border-gray-300 rounded hover:bg-gray-50">
                    Cancel
                </a>
            </div>
        </form>
    </div>
</body>

</html>