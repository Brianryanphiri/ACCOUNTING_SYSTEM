<?php
// import_statement.php
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['user_id'])) {
    require_once __DIR__ . '/../../includes/config.php';
    header("Location: " . BASE_URL . "auth/login.php");
    exit;
}

require_once __DIR__ . '/../../includes/db_connect.php';

$user_id = $_SESSION['user_id'];

// Get user info
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user_result = $stmt->get_result();
$user = $user_result->fetch_assoc();

// Get bank accounts for import (filter by user_id)
$stmt = $conn->prepare("SELECT id, account_name, account_number, bank_name, currency FROM bank_accounts WHERE user_id = ? AND status = 'Active' ORDER BY account_name");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$accounts_result = $stmt->get_result();

// Get supported file formats
$supported_formats = [
    'csv' => ['text/csv', 'text/plain', 'application/vnd.ms-excel'],
    'xls' => ['application/vnd.ms-excel'],
    'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
    'pdf' => ['application/pdf'],
    'ofx' => ['application/x-ofx', 'application/ofx', 'text/x-ofx'],
    'qif' => ['application/x-qif', 'text/x-qif'],
    'mt940' => ['text/plain']
];

// Get import history (filter by user_id)
$stmt = $conn->prepare("SELECT * FROM statement_imports WHERE user_id = ? ORDER BY import_date DESC LIMIT 10");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$import_history_result = $stmt->get_result();

// Check if statement_imports table exists
$check_table = $conn->query("SHOW TABLES LIKE 'statement_imports'");
if ($check_table->num_rows == 0) {
    // Create statement_imports table with user_id column
    $create_table = "CREATE TABLE IF NOT EXISTS `statement_imports` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `user_id` int(11) NOT NULL DEFAULT 0,
        `bank_account_id` int(11) NOT NULL,
        `filename` varchar(255) NOT NULL,
        `file_type` varchar(50) NOT NULL,
        `import_date` date NOT NULL,
        `start_date` date DEFAULT NULL,
        `end_date` date DEFAULT NULL,
        `total_transactions` int(11) DEFAULT 0,
        `successful_imports` int(11) DEFAULT 0,
        `failed_imports` int(11) DEFAULT 0,
        `status` enum('Pending','Processing','Completed','Failed','Partial') DEFAULT 'Pending',
        `notes` text DEFAULT NULL,
        `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id`),
        KEY `user_id` (`user_id`),
        KEY `bank_account_id` (`bank_account_id`),
        KEY `import_date` (`import_date`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";
    $conn->query($create_table);
}

$page_title = "Import Bank Statement - AccuFlow";

// Process file upload
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['statement_file'])) {
    $bank_account_id = intval($_POST['bank_account_id']);
    $import_date = $_POST['import_date'];
    $description = isset($_POST['description']) ? trim($_POST['description']) : '';
    
    $errors = [];
    $success = [];
    
    // Validate inputs
    if (empty($bank_account_id)) {
        $errors[] = "Please select a bank account";
    }
    
    if (empty($import_date)) {
        $errors[] = "Import date is required";
    }
    
    // Validate bank account belongs to user
    if ($bank_account_id) {
        $check_account = $conn->prepare("SELECT id FROM bank_accounts WHERE id = ? AND user_id = ?");
        $check_account->bind_param("ii", $bank_account_id, $user_id);
        $check_account->execute();
        if ($check_account->get_result()->num_rows == 0) {
            $errors[] = "Invalid bank account selected";
        }
    }
    
    // Validate file
    $file = $_FILES['statement_file'];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        switch ($file['error']) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                $errors[] = "File is too large. Maximum size is " . ini_get('upload_max_filesize');
                break;
            case UPLOAD_ERR_PARTIAL:
                $errors[] = "File was only partially uploaded";
                break;
            case UPLOAD_ERR_NO_FILE:
                $errors[] = "No file was uploaded";
                break;
            default:
                $errors[] = "File upload error";
        }
    } else {
        // Check file size (max 10MB)
        if ($file['size'] > 10 * 1024 * 1024) {
            $errors[] = "File size exceeds 10MB limit";
        }
        
        // Check file type
        $file_info = pathinfo($file['name']);
        $extension = strtolower($file_info['extension'] ?? '');
        $mime_type = mime_content_type($file['tmp_name']);
        
        if (!isset($supported_formats[$extension])) {
            $errors[] = "Unsupported file format. Supported formats: CSV, Excel, PDF, OFX, QIF";
        } elseif (!in_array($mime_type, $supported_formats[$extension])) {
            $errors[] = "Invalid file type for .$extension extension";
        }
    }
    
    if (empty($errors)) {
        // Create upload directory if it doesn't exist
        $upload_dir = __DIR__ . '/../../uploads/statements/';
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        // Generate unique filename
        $unique_name = uniqid() . '_' . time() . '.' . $extension;
        $upload_path = $upload_dir . $unique_name;
        
        if (move_uploaded_file($file['tmp_name'], $upload_path)) {
            // Start transaction
            $conn->begin_transaction();
            
            try {
                // Record import in database with user_id
                $stmt = $conn->prepare("INSERT INTO statement_imports (user_id, bank_account_id, filename, file_type, import_date, status, notes, created_at) VALUES (?, ?, ?, ?, ?, 'Processing', ?, NOW())");
                $original_filename = $file['name'];
                $stmt->bind_param("iissss", $user_id, $bank_account_id, $original_filename, $extension, $import_date, $description);
                
                if (!$stmt->execute()) {
                    throw new Exception("Failed to record import: " . $conn->error);
                }
                
                $import_id = $stmt->insert_id;
                
                // Process the file based on type
                $processed_data = processStatementFile($upload_path, $extension, $bank_account_id, $user_id);
                
                if ($processed_data['success']) {
                    // Update import record with results
                    $stmt = $conn->prepare("UPDATE statement_imports SET 
                        start_date = ?, 
                        end_date = ?, 
                        total_transactions = ?, 
                        successful_imports = ?, 
                        failed_imports = ?, 
                        status = ?,
                        notes = CONCAT(notes, ?)
                        WHERE id = ?");
                    
                    $start_date = $processed_data['start_date'] ?? null;
                    $end_date = $processed_data['end_date'] ?? null;
                    $total = $processed_data['total_transactions'] ?? 0;
                    $successful = $processed_data['successful_imports'] ?? 0;
                    $failed = $processed_data['failed_imports'] ?? 0;
                    $status = $processed_data['status'] ?? 'Completed';
                    $process_notes = $processed_data['notes'] ?? '';
                    
                    if (!empty($process_notes)) {
                        $process_notes = "\n\nProcessing Results:\n" . $process_notes;
                    }
                    
                    $stmt->bind_param("ssiiissi", $start_date, $end_date, $total, $successful, $failed, $status, $process_notes, $import_id);
                    $stmt->execute();
                    
                    $conn->commit();
                    
                    $_SESSION['success'] = "Statement imported successfully! " . 
                        ($successful > 0 ? "{$successful} transactions imported. " : "") . 
                        ($failed > 0 ? "{$failed} transactions failed." : "");
                    
                    // Store import results for display
                    $_SESSION['import_results'] = $processed_data;
                    $_SESSION['import_results']['import_id'] = $import_id;
                    $_SESSION['import_results']['filename'] = $original_filename;
                    
                    header("Location: import_statement.php?results=true");
                    exit;
                    
                } else {
                    throw new Exception("Failed to process file: " . ($processed_data['error'] ?? 'Unknown error'));
                }
                
            } catch (Exception $e) {
                $conn->rollback();
                
                // Delete uploaded file
                if (file_exists($upload_path)) {
                    unlink($upload_path);
                }
                
                $error = "Import failed: " . $e->getMessage();
            }
        } else {
            $error = "Failed to save uploaded file";
        }
    } else {
        $error = implode("<br>", $errors);
    }
}

// Function to process statement files
function processStatementFile($file_path, $file_type, $account_id, $user_id) {
    global $conn;
    
    $result = [
        'success' => false,
        'total_transactions' => 0,
        'successful_imports' => 0,
        'failed_imports' => 0,
        'start_date' => null,
        'end_date' => null,
        'notes' => '',
        'error' => null
    ];
    
    try {
        switch ($file_type) {
            case 'csv':
                $data = processCSV($file_path);
                break;
            case 'xls':
            case 'xlsx':
                $data = processExcel($file_path);
                break;
            case 'pdf':
                $data = processPDF($file_path);
                break;
            case 'ofx':
                $data = processOFX($file_path);
                break;
            case 'qif':
                $data = processQIF($file_path);
                break;
            case 'mt940':
                $data = processMT940($file_path);
                break;
            default:
                throw new Exception("Unsupported file type: {$file_type}");
        }
        
        if (!empty($data['transactions'])) {
            $result['total_transactions'] = count($data['transactions']);
            $result['start_date'] = $data['start_date'] ?? null;
            $result['end_date'] = $data['end_date'] ?? null;
            
            // Import transactions
            foreach ($data['transactions'] as $transaction) {
                try {
                    // Check if transaction already exists (by reference or date+amount) - filter by bank_account_id
                    $check_stmt = $conn->prepare("SELECT id FROM bank_transactions WHERE 
                        bank_account_id = ? AND 
                        transaction_date = ? AND 
                        amount = ? AND 
                        description = ? 
                        LIMIT 1");
                    
                    $check_stmt->bind_param("isds", 
                        $account_id, 
                        $transaction['date'], 
                        $transaction['amount'], 
                        $transaction['description']
                    );
                    $check_stmt->execute();
                    
                    if ($check_stmt->get_result()->num_rows == 0) {
                        // Insert new transaction with user_id
                        $stmt = $conn->prepare("INSERT INTO bank_transactions 
                            (user_id, bank_account_id, transaction_date, description, reference, amount, 
                             transaction_type, status, category, payee_payer, created_at) 
                            VALUES (?, ?, ?, ?, ?, ?, 'Pending', 'Import', ?, NOW())");
                        
                        $transaction_type = $transaction['amount'] >= 0 ? 'Deposit' : 'Withdrawal';
                        $payee_payer = $transaction['payee'] ?? $transaction['description'];
                        $reference = $transaction['reference'] ?? generateTransactionReference();
                        
                        $stmt->bind_param("iisssdss", 
                            $user_id,
                            $account_id,
                            $transaction['date'],
                            $transaction['description'],
                            $reference,
                            abs($transaction['amount']),
                            $transaction_type,
                            $payee_payer
                        );
                        
                        if ($stmt->execute()) {
                            $result['successful_imports']++;
                        } else {
                            $result['failed_imports']++;
                            $result['notes'] .= "Failed to import transaction: " . $conn->error . "\n";
                        }
                    } else {
                        $result['notes'] .= "Skipped duplicate transaction: {$transaction['description']}\n";
                    }
                    
                } catch (Exception $e) {
                    $result['failed_imports']++;
                    $result['notes'] .= "Error importing transaction: " . $e->getMessage() . "\n";
                }
            }
            
            $result['success'] = true;
            $result['notes'] .= "Import completed: {$result['successful_imports']} successful, {$result['failed_imports']} failed.\n";
            
        } else {
            $result['notes'] = "No transactions found in file.\n";
            $result['success'] = true; // No transactions is not an error
        }
        
    } catch (Exception $e) {
        $result['error'] = $e->getMessage();
    }
    
    return $result;
}

// Helper function to generate transaction reference
function generateTransactionReference() {
    return "IMP-" . date('Ymd') . "-" . str_pad(rand(1000, 9999), 4, '0', STR_PAD_LEFT);
}

// Sample processing functions (simplified - you'd implement actual parsing)
function processCSV($file_path) {
    $data = ['transactions' => [], 'start_date' => null, 'end_date' => null];
    
    if (($handle = fopen($file_path, 'r')) !== FALSE) {
        $headers = fgetcsv($handle);
        
        while (($row = fgetcsv($handle)) !== FALSE) {
            if (count($row) >= 4) {
                $transaction = [
                    'date' => $row[0],
                    'description' => $row[1] ?? 'Imported Transaction',
                    'amount' => floatval($row[2] ?? 0),
                    'reference' => $row[3] ?? '',
                    'payee' => $row[4] ?? ''
                ];
                
                $data['transactions'][] = $transaction;
                
                // Track date range
                $transaction_date = strtotime($transaction['date']);
                if (!$data['start_date'] || $transaction_date < strtotime($data['start_date'])) {
                    $data['start_date'] = $transaction['date'];
                }
                if (!$data['end_date'] || $transaction_date > strtotime($data['end_date'])) {
                    $data['end_date'] = $transaction['date'];
                }
            }
        }
        fclose($handle);
    }
    
    return $data;
}

function processExcel($file_path) {
    // Simplified - in real implementation, use PHPExcel or PhpSpreadsheet
    return ['transactions' => [], 'start_date' => null, 'end_date' => null];
}

function processPDF($file_path) {
    // Simplified - in real implementation, use PDF parsing library
    return ['transactions' => [], 'start_date' => null, 'end_date' => null];
}

function processOFX($file_path) {
    // Simplified OFX parsing
    $data = ['transactions' => [], 'start_date' => null, 'end_date' => null];
    
    $content = file_get_contents($file_path);
    
    // Parse OFX format (simplified example)
    if (preg_match_all('/<STMTTRN>.*?<DTPOSTED>(\d{8}).*?<TRNAMT>([-\d\.]+).*?<MEMO>(.*?)<\/MEMO>.*?<\/STMTTRN>/s', $content, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $match) {
            $date = substr($match[1], 0, 4) . '-' . substr($match[1], 4, 2) . '-' . substr($match[1], 6, 2);
            $amount = floatval($match[2]);
            $description = trim($match[3]);
            
            $transaction = [
                'date' => $date,
                'description' => $description,
                'amount' => $amount,
                'reference' => '',
                'payee' => ''
            ];
            
            $data['transactions'][] = $transaction;
        }
    }
    
    return $data;
}

function processQIF($file_path) {
    // Simplified QIF parsing
    $data = ['transactions' => [], 'start_date' => null, 'end_date' => null];
    
    $content = file_get_contents($file_path);
    $lines = explode("\n", $content);
    
    $transaction = [];
    foreach ($lines as $line) {
        $line = trim($line);
        if (empty($line)) continue;
        
        $prefix = $line[0];
        $value = substr($line, 1);
        
        switch ($prefix) {
            case 'D': // Date
                $transaction['date'] = $value;
                break;
            case 'T': // Amount
                $transaction['amount'] = floatval($value);
                break;
            case 'P': // Payee/Description
                $transaction['description'] = $value;
                break;
            case 'M': // Memo
                $transaction['memo'] = $value;
                break;
            case '^': // End of transaction
                if (!empty($transaction)) {
                    $data['transactions'][] = $transaction;
                    $transaction = [];
                }
                break;
        }
    }
    
    return $data;
}

function processMT940($file_path) {
    // Simplified MT940 parsing
    $data = ['transactions' => [], 'start_date' => null, 'end_date' => null];
    
    $content = file_get_contents($file_path);
    
    // MT940 parsing would be more complex in real implementation
    return $data;
}

require_once __DIR__ . '/../../includes/header.php';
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
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        /* Import-themed background pattern */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='120' height='120' viewBox='0 0 120 120' xmlns='http://www.w3.org/2000/svg' opacity='0.15'%3E%3Cpath d='M60 20 L100 60 L60 100 L20 60 Z' fill='none' stroke='%230ea5e9' stroke-width='1.5'/%3E%3Cpath d='M40 40 L80 40 L80 80 L40 80 Z' fill='none' stroke='%230ea5e9' stroke-width='1.5'/%3E%3Cpath d='M50 50 L70 50 L70 70 L50 70 Z' fill='none' stroke='%230ea5e9' stroke-width='1.5'/%3E%3C/svg%3E");
            background-size: 120px;
            z-index: -1;
        }

        /* Floating Import Icons */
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
            color: #0ea5e9;
            font-size: 2.5rem;
            animation: float 25s infinite linear;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.1));
        }

        /* Main container */
        .main-container {
            margin-left: 16rem;
            width: calc(100% - 16rem);
            min-height: 100vh;
            padding: 0;
            position: relative;
            z-index: 1;
        }

        .content-wrapper {
            padding: 1.5rem 2rem;
            position: relative;
            z-index: 10;
        }

        /* Card styling */
        .card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            transition: all 0.3s ease;
            border: 1px solid rgba(255, 255, 255, 0.3);
            position: relative;
            z-index: 10;
        }

        .card:hover {
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
            transform: translateY(-5px);
        }

        .input-container {
            position: relative;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 14px;
            transition: all 0.3s ease;
            background: white;
        }

        .input-container:focus-within {
            border-color: #0ea5e9;
            box-shadow: 0 0 0 4px rgba(14, 165, 233, 0.15);
            transform: translateY(-2px);
        }

        .input-container label {
            position: absolute;
            top: -10px;
            left: 12px;
            background: white;
            padding: 0 8px;
            font-size: 13px;
            font-weight: 600;
            color: #0ea5e9;
            z-index: 10;
        }

        .input-container input,
        .input-container select,
        .input-container textarea {
            border: none;
            outline: none;
            width: 100%;
            background: transparent;
            font-size: 15px;
            color: #1f2937;
        }

        .alert {
            padding: 1rem 1.5rem;
            border-radius: 12px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            animation: slideIn 0.3s ease;
        }

        .alert-success {
            background: rgba(16, 185, 129, 0.1);
            border: 1px solid rgba(16, 185, 129, 0.3);
            color: #047857;
        }

        .alert-error {
            background: rgba(239, 68, 68, 0.1);
            border: 1px solid rgba(239, 68, 68, 0.3);
            color: #dc2626;
        }

        .alert-warning {
            background: rgba(245, 158, 11, 0.1);
            border: 1px solid rgba(245, 158, 11, 0.3);
            color: #d97706;
        }

        .alert-info {
            background: rgba(59, 130, 246, 0.1);
            border: 1px solid rgba(59, 130, 246, 0.3);
            color: #1d4ed8;
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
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

        .section-icon {
            width: 55px;
            height: 55px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            margin-right: 15px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
        }

        .btn {
            transition: all 0.3s ease;
            position: relative;
            z-index: 20;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.15);
        }

        .info-box {
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
            border: 1px solid #bae6fd;
            border-radius: 16px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }

        /* File upload area */
        .file-upload-area {
            border: 3px dashed #cbd5e1;
            border-radius: 16px;
            padding: 3rem 2rem;
            text-align: center;
            transition: all 0.3s ease;
            cursor: pointer;
            background: #f8fafc;
        }

        .file-upload-area:hover {
            border-color: #0ea5e9;
            background: #f0f9ff;
        }

        .file-upload-area.dragover {
            border-color: #10b981;
            background: #f0fdf4;
            transform: scale(1.02);
        }

        .file-icon {
            font-size: 4rem;
            color: #0ea5e9;
            margin-bottom: 1.5rem;
        }

        /* Format badges */
        .format-badge {
            display: inline-flex;
            align-items: center;
            padding: 6px 12px;
            margin: 4px;
            background: #e0f2fe;
            color: #0369a1;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .format-badge i {
            margin-right: 6px;
        }

        /* Progress bar */
        .progress-container {
            width: 100%;
            height: 8px;
            background: #e5e7eb;
            border-radius: 4px;
            overflow: hidden;
            margin: 1rem 0;
        }

        .progress-bar {
            height: 100%;
            background: linear-gradient(90deg, #0ea5e9, #3b82f6);
            border-radius: 4px;
            transition: width 0.5s ease;
            width: 0%;
        }

        /* Results table */
        .results-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1rem;
        }

        .results-table th,
        .results-table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #e5e7eb;
        }

        .results-table th {
            background: #f8fafc;
            font-weight: 600;
            color: #374151;
        }

        .results-table tr:hover {
            background: #f9fafb;
        }

        /* Status indicators */
        .status-indicator {
            display: inline-flex;
            align-items: center;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .status-success {
            background: rgba(16, 185, 129, 0.1);
            color: #047857;
        }

        .status-warning {
            background: rgba(245, 158, 11, 0.1);
            color: #d97706;
        }

        .status-error {
            background: rgba(239, 68, 68, 0.1);
            color: #dc2626;
        }

        .status-processing {
            background: rgba(59, 130, 246, 0.1);
            color: #1d4ed8;
        }

        /* Import animation */
        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.5; }
        }

        .pulse-animation {
            animation: pulse 2s infinite;
        }

        /* Modal styles */
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            animation: fadeIn 0.3s ease;
        }

        .modal-content {
            background: white;
            border-radius: 20px;
            max-width: 800px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.3);
            animation: scaleIn 0.3s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        @keyframes scaleIn {
            from { transform: scale(0.8); opacity: 0; }
            to { transform: scale(1); opacity: 1; }
        }
    </style>
</head>

<body>
    
    <!-- Background Elements -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-file-import" title="Import"></i>
        <i class="floating-icon fas fa-file-csv" title="CSV"></i>
        <i class="floating-icon fas fa-file-excel" title="Excel"></i>
        <i class="floating-icon fas fa-file-pdf" title="PDF"></i>
        <i class="floating-icon fas fa-database" title="Database"></i>
        <i class="floating-icon fas fa-cloud-upload-alt" title="Upload"></i>
    </div>
    
    <?php include __DIR__ . '/../../includes/sidebar.php'; ?>
    
    <div class="main-container">
        <div class="content-wrapper">
            <!-- Header -->
            <div class="flex items-center justify-between mb-8">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">
                        <i class="fas fa-file-import text-sky-600 mr-3"></i>Import Bank Statement
                    </h1>
                    <p class="text-gray-600">Upload and import transactions from bank statements</p>
                </div>
                <div class="flex items-center space-x-4">
                    <a href="banking.php"
                        class="px-5 py-2.5 border-2 border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-300 flex items-center shadow-md hover:shadow-lg btn">
                        <i class="fas fa-arrow-left mr-2"></i> Back to Banking
                    </a>
                    <div class="text-right">
                        <p class="text-sm text-gray-500">Secure file processing</p>
                        <p class="text-xs text-sky-600"><i class="fas fa-shield-alt mr-1"></i> Encrypted uploads</p>
                    </div>
                </div>
            </div>

            <!-- Alerts -->
            <?php if (isset($error)): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle mr-3 text-lg"></i>
                    <div>
                        <strong class="font-semibold">Error!</strong>
                        <p class="mt-1"><?= htmlspecialchars($error) ?></p>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle mr-3 text-lg"></i>
                    <div>
                        <strong class="font-semibold">Success!</strong>
                        <p class="mt-1"><?= htmlspecialchars($_SESSION['success']) ?></p>
                    </div>
                </div>
                <?php unset($_SESSION['success']); ?>
            <?php endif; ?>

            <!-- Import Results Modal -->
            <?php if (isset($_GET['results']) && isset($_SESSION['import_results'])): ?>
                <?php $results = $_SESSION['import_results']; ?>
                <div class="modal-overlay" id="resultsModal" style="display: flex;">
                    <div class="modal-content">
                        <div class="p-6">
                            <div class="flex items-center justify-between mb-6">
                                <h2 class="text-2xl font-bold text-gray-800">Import Results</h2>
                                <button onclick="closeResultsModal()" class="text-gray-400 hover:text-gray-600">
                                    <i class="fas fa-times text-xl"></i>
                                </button>
                            </div>

                            <div class="mb-6">
                                <div class="flex items-center space-x-4 mb-4">
                                    <div class="p-3 bg-green-100 rounded-lg">
                                        <i class="fas fa-file-import text-green-600 text-2xl"></i>
                                    </div>
                                    <div>
                                        <h3 class="font-bold text-gray-800">Import #<?= $results['import_id'] ?></h3>
                                        <p class="text-gray-600">File: <?= htmlspecialchars($results['filename']) ?></p>
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
                                    <div class="info-box text-center">
                                        <div class="text-3xl font-bold text-sky-600 mb-2"><?= $results['total_transactions'] ?? 0 ?></div>
                                        <div class="text-sm text-gray-600">Total Transactions</div>
                                    </div>
                                    <div class="info-box text-center">
                                        <div class="text-3xl font-bold text-green-600 mb-2"><?= $results['successful_imports'] ?? 0 ?></div>
                                        <div class="text-sm text-gray-600">Successfully Imported</div>
                                    </div>
                                    <div class="info-box text-center">
                                        <div class="text-3xl font-bold text-red-600 mb-2"><?= $results['failed_imports'] ?? 0 ?></div>
                                        <div class="text-sm text-gray-600">Failed Imports</div>
                                    </div>
                                </div>

                                <?php if (!empty($results['start_date']) && !empty($results['end_date'])): ?>
                                    <div class="info-box mb-6">
                                        <h4 class="font-semibold text-gray-800 mb-2">Date Range</h4>
                                        <p class="text-gray-600">
                                            From <?= date('M d, Y', strtotime($results['start_date'])) ?> 
                                            to <?= date('M d, Y', strtotime($results['end_date'])) ?>
                                        </p>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($results['notes'])): ?>
                                    <div class="info-box">
                                        <h4 class="font-semibold text-gray-800 mb-2">Import Notes</h4>
                                        <pre class="text-gray-600 text-sm whitespace-pre-wrap"><?= htmlspecialchars($results['notes']) ?></pre>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="flex justify-end space-x-4">
                                <a href="transactions.php?import_id=<?= $results['import_id'] ?>" 
                                   class="px-6 py-2.5 bg-sky-500 text-white rounded-lg hover:bg-sky-600 transition-all flex items-center btn">
                                    <i class="fas fa-eye mr-2"></i> View Transactions
                                </a>
                                <button onclick="closeResultsModal()" 
                                        class="px-6 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition-all flex items-center btn">
                                    <i class="fas fa-times mr-2"></i> Close
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                <?php unset($_SESSION['import_results']); ?>
            <?php endif; ?>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                <!-- Left Column: Import Form & Instructions -->
                <div class="lg:col-span-2">
                    <!-- Import Form -->
                    <div class="card p-8 mb-6">
                        <div class="flex items-center mb-8">
                            <div class="section-icon bg-gradient-to-br from-sky-100 to-sky-300 text-sky-700">
                                <i class="fas fa-file-import"></i>
                            </div>
                            <div>
                                <h2 class="text-2xl font-bold text-gray-800">Upload Statement</h2>
                                <p class="text-gray-600">Select bank account and upload statement file</p>
                            </div>
                        </div>

                        <form action="" method="POST" enctype="multipart/form-data" id="importForm" class="space-y-6">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div class="input-container">
                                    <label for="bank_account_id">Bank Account *</label>
                                    <select id="bank_account_id" name="bank_account_id" required>
                                        <option value="">Select Bank Account</option>
                                        <?php if ($accounts_result->num_rows > 0): ?>
                                            <?php while ($account = $accounts_result->fetch_assoc()): ?>
                                                <option value="<?= $account['id'] ?>" 
                                                    <?= (isset($_POST['bank_account_id']) && $_POST['bank_account_id'] == $account['id']) ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($account['account_name']) ?> 
                                                    (<?= htmlspecialchars($account['bank_name'] ?? 'Bank') ?>)
                                                    - <?= htmlspecialchars($account['currency']) ?>
                                                </option>
                                            <?php endwhile; ?>
                                        <?php endif; ?>
                                    </select>
                                </div>

                                <div class="input-container">
                                    <label for="import_date">Import Date *</label>
                                    <input type="date" id="import_date" name="import_date" required 
                                           value="<?= isset($_POST['import_date']) ? htmlspecialchars($_POST['import_date']) : date('Y-m-d') ?>">
                                </div>
                            </div>

                            <!-- File Upload Area -->
                            <div class="file-upload-area" id="fileUploadArea" onclick="document.getElementById('statement_file').click()">
                                <input type="file" id="statement_file" name="statement_file" accept=".csv,.xls,.xlsx,.pdf,.ofx,.qif,.mt940" 
                                       class="hidden" onchange="handleFileSelect(this)">
                                
                                <div class="file-icon">
                                    <i class="fas fa-cloud-upload-alt"></i>
                                </div>
                                
                                <h3 class="text-xl font-bold text-gray-800 mb-2">Drop your statement file here</h3>
                                <p class="text-gray-600 mb-4">or click to browse</p>
                                
                                <div id="selectedFile" class="hidden">
                                    <div class="flex items-center justify-center space-x-2 p-3 bg-white rounded-lg shadow-sm">
                                        <i class="fas fa-file text-sky-600"></i>
                                        <span id="fileName" class="font-medium text-gray-800"></span>
                                        <button type="button" onclick="clearFile()" class="text-red-500 hover:text-red-700">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    </div>
                                </div>
                                
                                <div class="mt-4">
                                    <p class="text-sm text-gray-500 mb-2">Supported formats:</p>
                                    <div class="flex flex-wrap justify-center">
                                        <span class="format-badge"><i class="fas fa-file-csv"></i> CSV</span>
                                        <span class="format-badge"><i class="fas fa-file-excel"></i> Excel</span>
                                        <span class="format-badge"><i class="fas fa-file-pdf"></i> PDF</span>
                                        <span class="format-badge"><i class="fas fa-file-alt"></i> OFX</span>
                                        <span class="format-badge"><i class="fas fa-file-invoice"></i> QIF</span>
                                        <span class="format-badge"><i class="fas fa-file-code"></i> MT940</span>
                                    </div>
                                </div>
                            </div>

                            <div class="input-container">
                                <label for="description">Import Description (Optional)</label>
                                <textarea id="description" name="description" rows="3" 
                                          placeholder="Add notes about this import, e.g., 'Monthly statement Jan 2024'"><?= isset($_POST['description']) ? htmlspecialchars($_POST['description']) : '' ?></textarea>
                            </div>

                            <!-- Import Progress (hidden by default) -->
                            <div id="importProgress" class="hidden">
                                <div class="mb-4">
                                    <div class="flex justify-between mb-2">
                                        <span class="text-sm font-medium text-gray-700">Processing file...</span>
                                        <span id="progressPercent" class="text-sm font-medium text-gray-700">0%</span>
                                    </div>
                                    <div class="progress-container">
                                        <div class="progress-bar" id="progressBar"></div>
                                    </div>
                                </div>
                                <div class="text-center">
                                    <div class="pulse-animation">
                                        <i class="fas fa-spinner fa-spin text-sky-600 text-xl mr-2"></i>
                                        <span class="text-gray-600">Processing your statement...</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Action Buttons -->
                            <div class="flex space-x-4">
                                <button type="submit" id="importButton" 
                                        class="flex-1 py-3 bg-gradient-to-r from-sky-500 to-sky-600 text-white rounded-xl hover:opacity-90 transition-all duration-300 font-medium flex items-center justify-center shadow-lg hover:shadow-xl btn">
                                    <i class="fas fa-file-import mr-2"></i> Import Statement
                                </button>

                                <button type="button" onclick="resetForm()" 
                                        class="px-6 py-3 border-2 border-gray-300 text-gray-700 rounded-xl hover:bg-gray-50 transition-all duration-300 font-medium flex items-center justify-center shadow-md hover:shadow-lg btn">
                                    <i class="fas fa-redo mr-2"></i> Reset
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- Import Instructions -->
                    <div class="card p-6">
                        <h2 class="text-xl font-bold text-gray-800 mb-6">Import Instructions</h2>
                        
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
                            <div class="text-center p-4 bg-sky-50 rounded-lg">
                                <div class="w-12 h-12 bg-sky-100 rounded-full flex items-center justify-center mx-auto mb-3">
                                    <i class="fas fa-download text-sky-600"></i>
                                </div>
                                <h4 class="font-semibold text-gray-800 mb-2">Download Statement</h4>
                                <p class="text-sm text-gray-600">Download statement from your bank in supported format</p>
                            </div>
                            
                            <div class="text-center p-4 bg-sky-50 rounded-lg">
                                <div class="w-12 h-12 bg-sky-100 rounded-full flex items-center justify-center mx-auto mb-3">
                                    <i class="fas fa-upload text-sky-600"></i>
                                </div>
                                <h4 class="font-semibold text-gray-800 mb-2">Upload File</h4>
                                <p class="text-sm text-gray-600">Upload the statement file using the form above</p>
                            </div>
                            
                            <div class="text-center p-4 bg-sky-50 rounded-lg">
                                <div class="w-12 h-12 bg-sky-100 rounded-full flex items-center justify-center mx-auto mb-3">
                                    <i class="fas fa-check-double text-sky-600"></i>
                                </div>
                                <h4 class="font-semibold text-gray-800 mb-2">Review & Import</h4>
                                <p class="text-sm text-gray-600">Review imported transactions and reconcile if needed</p>
                            </div>
                        </div>
                        
                        <div class="bg-gray-50 rounded-lg p-4">
                            <h4 class="font-semibold text-gray-800 mb-3">Tips for Successful Import:</h4>
                            <ul class="text-sm text-gray-600 space-y-2">
                                <li class="flex items-start">
                                    <i class="fas fa-check text-green-500 mr-2 mt-0.5"></i>
                                    <span>Ensure statement file is not password protected</span>
                                </li>
                                <li class="flex items-start">
                                    <i class="fas fa-check text-green-500 mr-2 mt-0.5"></i>
                                    <span>CSV files should have headers: Date, Description, Amount, Reference</span>
                                </li>
                                <li class="flex items-start">
                                    <i class="fas fa-check text-green-500 mr-2 mt-0.5"></i>
                                    <span>Dates should be in YYYY-MM-DD format for best results</span>
                                </li>
                                <li class="flex items-start">
                                    <i class="fas fa-check text-green-500 mr-2 mt-0.5"></i>
                                    <span>Large files may take longer to process. Please be patient</span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>

                <!-- Right Column: Import History & File Templates -->
                <div class="lg:col-span-1">
                    <!-- Import History -->
                    <div class="card p-6 mb-6">
                        <h2 class="text-xl font-bold text-gray-800 mb-6">Recent Imports</h2>
                        
                        <?php if ($import_history_result->num_rows > 0): ?>
                            <div class="space-y-4">
                                <?php while ($import = $import_history_result->fetch_assoc()): ?>
                                    <div class="p-3 bg-gray-50 rounded-lg hover:bg-gray-100 transition-colors">
                                        <div class="flex justify-between items-center mb-2">
                                            <span class="text-sm font-medium text-gray-700">
                                                <?= date('M d, Y', strtotime($import['import_date'])) ?>
                                            </span>
                                            <span class="status-indicator status-<?= strtolower($import['status']) ?>">
                                                <?= $import['status'] ?>
                                            </span>
                                        </div>
                                        <p class="text-sm text-gray-600 truncate mb-1"><?= htmlspecialchars($import['filename']) ?></p>
                                        <div class="flex justify-between text-xs text-gray-500">
                                            <span>Transactions: <?= $import['total_transactions'] ?></span>
                                            <span>Success: <?= $import['successful_imports'] ?></span>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            </div>
                            
                            <a href="import_history.php" class="block text-center mt-4 text-sky-600 hover:text-sky-700 font-medium">
                                <i class="fas fa-history mr-2"></i> View All History
                            </a>
                        <?php else: ?>
                            <div class="text-center py-8">
                                <i class="fas fa-history text-4xl text-gray-300 mb-4"></i>
                                <p class="text-gray-500">No import history found</p>
                                <p class="text-gray-400 text-sm mt-2">Upload your first statement to see history here</p>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- File Templates -->
                    <div class="card p-6">
                        <h2 class="text-xl font-bold text-gray-800 mb-6">Download Templates</h2>
                        
                        <div class="space-y-3">
                            <a href="download_template.php?type=csv" 
                               class="flex items-center justify-between p-3 bg-gray-50 rounded-lg hover:bg-gray-100 transition-colors btn">
                                <div class="flex items-center">
                                    <div class="w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center mr-3">
                                        <i class="fas fa-file-csv text-blue-600"></i>
                                    </div>
                                    <div>
                                        <h4 class="font-medium text-gray-800">CSV Template</h4>
                                        <p class="text-xs text-gray-600">Standard CSV format</p>
                                    </div>
                                </div>
                                <i class="fas fa-download text-gray-400"></i>
                            </a>
                            
                            <a href="download_template.php?type=excel" 
                               class="flex items-center justify-between p-3 bg-gray-50 rounded-lg hover:bg-gray-100 transition-colors btn">
                                <div class="flex items-center">
                                    <div class="w-10 h-10 bg-green-100 rounded-lg flex items-center justify-center mr-3">
                                        <i class="fas fa-file-excel text-green-600"></i>
                                    </div>
                                    <div>
                                        <h4 class="font-medium text-gray-800">Excel Template</h4>
                                        <p class="text-xs text-gray-600">Excel spreadsheet format</p>
                                    </div>
                                </div>
                                <i class="fas fa-download text-gray-400"></i>
                            </a>
                            
                            <a href="download_template.php?type=qif" 
                               class="flex items-center justify-between p-3 bg-gray-50 rounded-lg hover:bg-gray-100 transition-colors btn">
                                <div class="flex items-center">
                                    <div class="w-10 h-10 bg-purple-100 rounded-lg flex items-center justify-center mr-3">
                                        <i class="fas fa-file-invoice text-purple-600"></i>
                                    </div>
                                    <div>
                                        <h4 class="font-medium text-gray-800">QIF Template</h4>
                                        <p class="text-xs text-gray-600">Quicken Interchange Format</p>
                                    </div>
                                </div>
                                <i class="fas fa-download text-gray-400"></i>
                            </a>
                        </div>
                        
                        <div class="mt-6 p-4 bg-yellow-50 rounded-lg border border-yellow-200">
                            <h4 class="font-semibold text-yellow-800 mb-2">
                                <i class="fas fa-lightbulb mr-2"></i>Pro Tip
                            </h4>
                            <p class="text-sm text-yellow-700">
                                Use templates to format your data before importing. This ensures higher success rates and accurate transaction mapping.
                            </p>
                        </div>
                    </div>

                    <!-- Supported Banks -->
                    <div class="card p-6 mt-6">
                        <h2 class="text-xl font-bold text-gray-800 mb-6">Supported Banks</h2>
                        
                        <div class="space-y-3">
                            <div class="flex items-center">
                                <div class="w-8 h-8 bg-gray-100 rounded-full flex items-center justify-center mr-3">
                                    <i class="fas fa-university text-gray-600"></i>
                                </div>
                                <span class="text-gray-700">Standard Bank</span>
                            </div>
                            
                            <div class="flex items-center">
                                <div class="w-8 h-8 bg-gray-100 rounded-full flex items-center justify-center mr-3">
                                    <i class="fas fa-university text-gray-600"></i>
                                </div>
                                <span class="text-gray-700">National Bank</span>
                            </div>
                            
                            <div class="flex items-center">
                                <div class="w-8 h-8 bg-gray-100 rounded-full flex items-center justify-center mr-3">
                                    <i class="fas fa-university text-gray-600"></i>
                                </div>
                                <span class="text-gray-700">Ecobank</span>
                            </div>
                            
                            <div class="flex items-center">
                                <div class="w-8 h-8 bg-gray-100 rounded-full flex items-center justify-center mr-3">
                                    <i class="fas fa-university text-gray-600"></i>
                                </div>
                                <span class="text-gray-700">FNB</span>
                            </div>
                            
                            <div class="flex items-center">
                                <div class="w-8 h-8 bg-gray-100 rounded-full flex items-center justify-center mr-3">
                                    <i class="fas fa-university text-gray-600"></i>
                                </div>
                                <span class="text-gray-700">And many more...</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // File upload handling
        const fileUploadArea = document.getElementById('fileUploadArea');
        const statementFileInput = document.getElementById('statement_file');
        const selectedFileDiv = document.getElementById('selectedFile');
        const fileNameSpan = document.getElementById('fileName');
        const importButton = document.getElementById('importButton');
        const importProgress = document.getElementById('importProgress');
        const progressBar = document.getElementById('progressBar');
        const progressPercent = document.getElementById('progressPercent');

        // Drag and drop functionality
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
            fileUploadArea.addEventListener(eventName, preventDefaults, false);
        });

        function preventDefaults(e) {
            e.preventDefault();
            e.stopPropagation();
        }

        ['dragenter', 'dragover'].forEach(eventName => {
            fileUploadArea.addEventListener(eventName, highlight, false);
        });

        ['dragleave', 'drop'].forEach(eventName => {
            fileUploadArea.addEventListener(eventName, unhighlight, false);
        });

        function highlight() {
            fileUploadArea.classList.add('dragover');
        }

        function unhighlight() {
            fileUploadArea.classList.remove('dragover');
        }

        fileUploadArea.addEventListener('drop', handleDrop, false);

        function handleDrop(e) {
            const dt = e.dataTransfer;
            const files = dt.files;
            
            if (files.length > 0) {
                statementFileInput.files = files;
                handleFileSelect(statementFileInput);
            }
        }

        function handleFileSelect(input) {
            const file = input.files[0];
            if (file) {
                // Validate file size (10MB max)
                if (file.size > 10 * 1024 * 1024) {
                    alert('File size exceeds 10MB limit. Please choose a smaller file.');
                    clearFile();
                    return;
                }

                // Validate file type
                const validExtensions = ['.csv', '.xls', '.xlsx', '.pdf', '.ofx', '.qif', '.mt940'];
                const fileExtension = '.' + file.name.split('.').pop().toLowerCase();
                
                if (!validExtensions.includes(fileExtension)) {
                    alert('Unsupported file type. Please upload a CSV, Excel, PDF, OFX, QIF, or MT940 file.');
                    clearFile();
                    return;
                }

                fileNameSpan.textContent = file.name;
                selectedFileDiv.classList.remove('hidden');
                importButton.disabled = false;
            }
        }

        function clearFile() {
            statementFileInput.value = '';
            selectedFileDiv.classList.add('hidden');
            fileNameSpan.textContent = '';
            importButton.disabled = true;
        }

        // Form submission with progress
        document.getElementById('importForm').addEventListener('submit', function(e) {
            const file = statementFileInput.files[0];
            const account = document.getElementById('bank_account_id').value;
            const importDate = document.getElementById('import_date').value;

            // Basic validation
            if (!file) {
                e.preventDefault();
                alert('Please select a file to upload.');
                return;
            }

            if (!account) {
                e.preventDefault();
                alert('Please select a bank account.');
                return;
            }

            if (!importDate) {
                e.preventDefault();
                alert('Please select an import date.');
                return;
            }

            // Show progress bar
            importProgress.classList.remove('hidden');
            importButton.disabled = true;
            importButton.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Importing...';

            // Simulate progress for large files
            const fileSizeMB = file.size / (1024 * 1024);
            let progress = 0;
            const progressInterval = setInterval(() => {
                if (progress < 90) {
                    progress += 10;
                    progressBar.style.width = `${progress}%`;
                    progressPercent.textContent = `${progress}%`;
                }
            }, 500);

            // Clear interval when form actually submits
            setTimeout(() => {
                clearInterval(progressInterval);
                progressBar.style.width = '100%';
                progressPercent.textContent = '100%';
            }, 3000);
        });

        // Reset form
        function resetForm() {
            document.getElementById('importForm').reset();
            clearFile();
            importProgress.classList.add('hidden');
            importButton.disabled = true;
            importButton.innerHTML = '<i class="fas fa-file-import mr-2"></i> Import Statement';
            progressBar.style.width = '0%';
            progressPercent.textContent = '0%';
        }

        // Close results modal
        function closeResultsModal() {
            document.getElementById('resultsModal').style.display = 'none';
            // Remove results parameter from URL
            const url = new URL(window.location);
            url.searchParams.delete('results');
            window.history.replaceState({}, '', url);
        }

        // Show results modal if parameter present
        document.addEventListener('DOMContentLoaded', function() {
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.has('results')) {
                const modal = document.getElementById('resultsModal');
                if (modal) {
                    modal.style.display = 'flex';
                }
            }
        });

        // Initialize file size validation
        statementFileInput.addEventListener('change', function() {
            const file = this.files[0];
            if (file && file.size > 10 * 1024 * 1024) {
                alert('File size exceeds 10MB limit. Please choose a smaller file.');
                clearFile();
            }
        });

        // Enable import button when all required fields are filled
        function checkFormValidity() {
            const file = statementFileInput.files[0];
            const account = document.getElementById('bank_account_id').value;
            const importDate = document.getElementById('import_date').value;
            
            importButton.disabled = !(file && account && importDate);
        }

        document.getElementById('bank_account_id').addEventListener('change', checkFormValidity);
        document.getElementById('import_date').addEventListener('change', checkFormValidity);
        statementFileInput.addEventListener('change', checkFormValidity);

        // Initialize
        checkFormValidity();
    </script>

</body>

</html>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>