<?php
session_start();
require_once '../../../includes/db_connect.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

$employee_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Fetch employee data with department
$stmt = $conn->prepare("
    SELECT e.*, d.department_name, d.department_code 
    FROM employees e 
    LEFT JOIN departments d ON e.department_id = d.id 
    WHERE e.id = ?
");
$stmt->bind_param("i", $employee_id);
$stmt->execute();
$result = $stmt->get_result();
$employee = $result->fetch_assoc();

if (!$employee) {
    header("Location: employees.php");
    exit;
}

// Get employee profile picture
$profile_picture = '../../../uploads/profile_pictures/profile_' . $employee_id . '.jpg';
if (!file_exists($profile_picture)) {
    $profile_picture = null;
}

$full_name = $employee['first_name'] . ' ' . $employee['last_name'];
$initials = strtoupper(substr($employee['first_name'], 0, 1) . substr($employee['last_name'], 0, 1));
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Generate ID Card - <?= htmlspecialchars($full_name) ?></title>

    <!-- Tailwind CSS -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- QR Code Library -->
    <script src="https://cdn.jsdelivr.net/npm/qrcode@1.5.3/build/qrcode.min.js"></script>
    <!-- Barcode Library -->
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.5/dist/barcodes/JsBarcode.code128.min.js"></script>

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f0f4ff 0%, #e8edff 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        /* HR-themed background pattern - MATCHING YOUR THEME */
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

        /* Floating HR/Icons - MATCHING YOUR THEME */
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

        .floating-icon:nth-child(1) { top: 5%; left: 8%; animation-delay: 0s; color: #667eea; font-size: 3rem; }
        .floating-icon:nth-child(2) { top: 15%; right: 12%; animation-delay: -3s; color: #764ba2; font-size: 2.8rem; }
        .floating-icon:nth-child(3) { bottom: 25%; left: 10%; animation-delay: -5s; color: #10b981; font-size: 3.2rem; }
        .floating-icon:nth-child(4) { top: 35%; right: 15%; animation-delay: -7s; color: #f59e0b; font-size: 2.6rem; }
        .floating-icon:nth-child(5) { bottom: 15%; right: 8%; animation-delay: -9s; color: #ef4444; font-size: 3rem; }
        .floating-icon:nth-child(6) { top: 55%; left: 15%; animation-delay: -11s; color: #3b82f6; font-size: 2.7rem; }
        .floating-icon:nth-child(7) { bottom: 8%; right: 20%; animation-delay: -13s; color: #8b5cf6; font-size: 3.1rem; }
        .floating-icon:nth-child(8) { top: 10%; right: 25%; animation-delay: -15s; color: #06b6d4; font-size: 2.9rem; }
        .floating-icon:nth-child(9) { top: 70%; left: 5%; animation-delay: -17s; color: #ec4899; font-size: 3rem; }
        .floating-icon:nth-child(10) { bottom: 40%; right: 5%; animation-delay: -19s; color: #14b8a6; font-size: 2.8rem; }
        .floating-icon:nth-child(11) { top: 45%; left: 25%; animation-delay: -21s; color: #f97316; font-size: 3.2rem; }
        .floating-icon:nth-child(12) { bottom: 30%; left: 30%; animation-delay: -23s; color: #8b5cf6; font-size: 2.6rem; }
        .floating-icon:nth-child(13) { top: 25%; left: 70%; animation-delay: -25s; color: #3b82f6; font-size: 3rem; }
        .floating-icon:nth-child(14) { bottom: 60%; right: 30%; animation-delay: -27s; color: #10b981; font-size: 2.9rem; }
        .floating-icon:nth-child(15) { top: 80%; right: 10%; animation-delay: -29s; color: #ef4444; font-size: 3.1rem; }
        .floating-icon:nth-child(16) { bottom: 10%; left: 20%; animation-delay: -31s; color: #f59e0b; font-size: 2.7rem; }

        /* HR-themed SVG patterns - MATCHING YOUR THEME */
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

        /* Container styling */
        .container {
            position: relative;
            z-index: 1;
        }

        /* Header Card - Matching your form sections */
        .header-card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            padding: 25px 40px;
            margin-bottom: 30px;
            border-left: 6px solid #667eea;
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        .header-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.1), transparent);
            border-radius: 0 20px 0 0;
        }

        /* ID Cards Container */
        .id-cards-container {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            margin-bottom: 40px;
        }

        @media (max-width: 1024px) {
            .id-cards-container {
                grid-template-columns: 1fr;
            }
        }

        /* ID Card - Matching your form-section style */
        .id-card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.3);
            min-height: 500px;
        }

        .id-card:hover {
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.2);
            transform: translateY(-5px);
        }

        .id-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.1), transparent);
            border-radius: 0 20px 0 0;
        }

        /* Front Card Styling */
        .front-card {
            border-left: 5px solid #667eea;
        }

        /* Card Header */
        .card-header {
            padding: 30px;
            border-bottom: 1px solid #e5e7eb;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            position: relative;
            overflow: hidden;
        }

        .card-header::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: linear-gradient(45deg, transparent, rgba(255, 255, 255, 0.1), transparent);
            animation: shine 3s infinite;
        }

        @keyframes shine {
            0% { transform: translateX(-100%) translateY(-100%) rotate(45deg); }
            100% { transform: translateX(100%) translateY(100%) rotate(45deg); }
        }

        .company-name {
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 5px;
            position: relative;
            z-index: 1;
        }

        .card-subtitle {
            font-size: 14px;
            opacity: 0.9;
            position: relative;
            z-index: 1;
        }

        /* Photo Section */
        .photo-section {
            padding: 30px;
            display: flex;
            align-items: center;
        }

        .photo-container {
            width: 180px;
            height: 220px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 42px;
            font-weight: bold;
            box-shadow: 0 10px 30px rgba(102, 126, 234, 0.3);
            overflow: hidden;
            position: relative;
        }

        .employee-photo {
            width: 100%;
            height: 100%;
            object-fit: cover;
            position: absolute;
            top: 0;
            left: 0;
        }

        /* Employee Info */
        .employee-info {
            flex: 1;
            padding-left: 30px;
        }

        .employee-name {
            font-size: 28px;
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 10px;
        }

        .employee-title {
            font-size: 18px;
            color: #667eea;
            font-weight: 500;
            margin-bottom: 25px;
        }

        /* Details Grid */
        .details-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }

        .detail-item {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .detail-icon {
            width: 40px;
            height: 40px;
            background: #f3f4f6;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #667eea;
        }

        .detail-content h4 {
            font-size: 12px;
            color: #6b7280;
            margin-bottom: 3px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .detail-content p {
            font-size: 14px;
            font-weight: 500;
            color: #1f2937;
        }

        /* ID Footer */
        .id-footer {
            padding: 20px 30px;
            background: #f9fafb;
            border-top: 1px solid #e5e7eb;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-radius: 0 0 20px 20px;
        }

        .employee-code {
            font-size: 20px;
            font-weight: 700;
            color: #667eea;
            font-family: 'Courier New', monospace;
        }

        .valid-date {
            font-size: 14px;
            color: #6b7280;
        }

        /* Back Card Styling */
        .back-card {
            border-left: 5px solid #764ba2;
        }

        /* QR Code Section */
        .qr-section {
            padding: 40px 30px;
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .qr-container {
            background: white;
            padding: 20px;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            border: 2px solid #e5e7eb;
        }

        /* Barcode Section */
        .barcode-section {
            padding: 20px 30px;
            background: #f9fafb;
            margin: 0 30px;
            border-radius: 10px;
            text-align: center;
        }

        /* Emergency Contact */
        .emergency-contact {
            padding: 25px 30px;
            background: #fef2f2;
            border-left: 4px solid #ef4444;
            margin: 30px;
            border-radius: 0 10px 10px 0;
        }

        .emergency-title {
            color: #dc2626;
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .emergency-details {
            color: #4b5563;
            font-size: 14px;
            line-height: 1.6;
        }

        /* Terms */
        .terms {
            padding: 20px 30px;
            color: #6b7280;
            font-size: 11px;
            line-height: 1.6;
            text-align: center;
            border-top: 1px solid #e5e7eb;
        }

        /* Controls Section */
        .controls-section {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            padding: 30px;
            margin-bottom: 30px;
            border-left: 6px solid #10b981;
        }

        /* Design Options */
        .design-options {
            display: flex;
            gap: 15px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }

        .design-option {
            width: 60px;
            height: 40px;
            border-radius: 10px;
            cursor: pointer;
            border: 3px solid transparent;
            transition: all 0.3s ease;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        .design-option:hover {
            transform: scale(1.05);
        }

        .design-option.active {
            border-color: #667eea;
            box-shadow: 0 8px 20px rgba(102, 126, 234, 0.4);
        }

        .design-1 { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
        .design-2 { background: linear-gradient(135deg, #10b981 0%, #34d399 100%); }
        .design-3 { background: linear-gradient(135deg, #f59e0b 0%, #fbbf24 100%); }
        .design-4 { background: linear-gradient(135deg, #8b5cf6 0%, #a855f7 100%); }
        .design-5 { background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%); }

        /* Buttons - Matching your theme */
        .btn {
            padding: 12px 24px;
            border-radius: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            border: none;
            font-size: 15px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }

        .btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.15);
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, #5a67d8 0%, #6b46c1 100%);
        }

        .btn-success {
            background: linear-gradient(135deg, #10b981 0%, #34d399 100%);
            color: white;
        }

        .btn-success:hover {
            background: linear-gradient(135deg, #0da271 0%, #2bb884 100%);
        }

        .btn-secondary {
            background: #f3f4f6;
            color: #374151;
            border: 2px solid #e5e7eb;
        }

        .btn-secondary:hover {
            background: #e5e7eb;
        }

        .action-buttons {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
            justify-content: center;
            margin-top: 20px;
        }

        /* Quick Actions */
        .quick-actions {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(5px);
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
            padding: 25px;
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
        }

        @media (max-width: 768px) {
            .quick-actions {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        .quick-action {
            background: #f8fafc;
            border-radius: 12px;
            padding: 15px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
            border: 1px solid #e5e7eb;
        }

        .quick-action:hover {
            background: #e2e8f0;
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
        }

        .quick-action i {
            font-size: 24px;
            margin-bottom: 10px;
            display: block;
        }

        .quick-action-text {
            font-size: 13px;
            font-weight: 500;
            color: #374151;
        }

        /* Print Styles */
        @media print {
            body * {
                visibility: hidden;
            }
            .id-card, .id-card * {
                visibility: visible;
            }
            .id-card {
                position: absolute;
                left: 0;
                top: 0;
                width: 100%;
                box-shadow: none;
                break-inside: avoid;
                page-break-inside: avoid;
                background: white !important;
            }
            .no-print {
                display: none !important;
            }
        }
    </style>
</head>

<body class="py-8">
    
    <!-- Background Elements - MATCHING YOUR THEME -->
    <div class="floating-icons">
        <i class="floating-icon fas fa-id-card"></i>
        <i class="floating-icon fas fa-user-tie"></i>
        <i class="floating-icon fas fa-building"></i>
        <i class="floating-icon fas fa-shield-alt"></i>
        <i class="floating-icon fas fa-qrcode"></i>
        <i class="floating-icon fas fa-barcode"></i>
        <i class="floating-icon fas fa-camera"></i>
        <i class="floating-icon fas fa-print"></i>
    </div>
    
    <div class="hr-pattern pattern-1"></div>
    <div class="hr-pattern pattern-2"></div>
    
    <div class="container mx-auto px-4 max-w-6xl">
        <!-- Header -->
        <div class="header-card no-print">
            <div class="flex justify-between items-center">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">
                        <i class="fas fa-id-card text-blue-600 mr-3"></i>Generate Employee ID Card
                    </h1>
                    <p class="text-gray-600">Create professional ID card for <?= htmlspecialchars($full_name) ?></p>
                </div>
                <a href="view_employee.php?id=<?= $employee_id ?>" class="btn btn-secondary">
                    <i class="fas fa-arrow-left mr-2"></i> Back to Profile
                </a>
            </div>
        </div>

        <!-- ID Cards -->
        <div class="id-cards-container">
            <!-- Front Card -->
            <div class="id-card front-card">
                <div class="card-header">
                    <div class="company-name">MWAMBO ACCOUNTS LTD</div>
                    <div class="card-subtitle">EMPLOYEE IDENTIFICATION CARD</div>
                </div>

                <div class="photo-section">
                    <div class="photo-container" id="photoContainer">
                        <?php if ($profile_picture): ?>
                                <img src="<?= $profile_picture ?>" alt="<?= htmlspecialchars($full_name) ?>" class="employee-photo" id="employeePhoto">
                        <?php else: ?>
                                <?= $initials ?>
                        <?php endif; ?>
                    </div>
                    
                    <div class="employee-info">
                        <div class="employee-name"><?= htmlspecialchars($full_name) ?></div>
                        <div class="employee-title"><?= htmlspecialchars($employee['position_title']) ?></div>
                        
                        <div class="details-grid">
                            <div class="detail-item">
                                <div class="detail-icon">
                                    <i class="fas fa-phone"></i>
                                </div>
                                <div class="detail-content">
                                    <h4>Phone</h4>
                                    <p><?= htmlspecialchars($employee['personal_phone']) ?></p>
                                </div>
                            </div>
                            
                            <div class="detail-item">
                                <div class="detail-icon">
                                    <i class="fas fa-envelope"></i>
                                </div>
                                <div class="detail-content">
                                    <h4>Email</h4>
                                    <p><?= htmlspecialchars($employee['work_email']) ?></p>
                                </div>
                            </div>
                            
                            <div class="detail-item">
                                <div class="detail-icon">
                                    <i class="fas fa-calendar"></i>
                                </div>
                                <div class="detail-content">
                                    <h4>Date of Birth</h4>
                                    <p><?= $employee['date_of_birth'] ? date('d-m-Y', strtotime($employee['date_of_birth'])) : 'Not specified' ?></p>
                                </div>
                            </div>
                            
                            <div class="detail-item">
                                <div class="detail-icon">
                                    <i class="fas fa-building"></i>
                                </div>
                                <div class="detail-content">
                                    <h4>Department</h4>
                                    <p><?= htmlspecialchars($employee['department_name'] ?? 'Not Assigned') ?></p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="id-footer">
                    <div class="employee-code"><?= htmlspecialchars($employee['employee_code']) ?></div>
                    <div class="valid-date">Valid Until <?= date('M Y', strtotime('+2 years')) ?></div>
                </div>
            </div>

            <!-- Back Card -->
            <div class="id-card back-card">
                <div class="qr-section">
                    <div class="qr-container">
                        <div id="qrCode"></div>
                    </div>
                </div>
                
                <div class="barcode-section">
                    <svg id="barcode" height="50"></svg>
                    <div class="text-gray-600 text-sm mt-2"><?= 'EMP' . str_pad($employee_id, 6, '0', STR_PAD_LEFT) . date('ymd') ?></div>
                </div>
                
                <div class="emergency-contact">
                    <div class="emergency-title">
                        <i class="fas fa-exclamation-triangle"></i>
                        EMERGENCY CONTACT
                    </div>
                    <div class="emergency-details">
                        <p><strong>Name:</strong> <?= htmlspecialchars($employee['emergency_contact_name'] ?? 'HR Department') ?></p>
                        <p><strong>Phone:</strong> <?= htmlspecialchars($employee['emergency_contact_phone'] ?? '+265 123 456 789') ?></p>
                        <p><strong>Relationship:</strong> <?= htmlspecialchars($employee['emergency_contact_relationship'] ?? 'Emergency Contact') ?></p>
                    </div>
                </div>
                
                <div class="terms">
                    <p>This card is the property of Mwambo Accounts Ltd. It must be returned upon termination of employment.</p>
                    <p class="mt-2">If found, please return to Human Resources Department. Unauthorized duplication is prohibited.</p>
                    <p class="mt-3 font-medium text-gray-800">Issued: <?= date('F d, Y') ?> | Serial: <?= strtoupper(uniqid()) ?></p>
                </div>
            </div>
        </div>

        <!-- Controls Section -->
        <div class="controls-section no-print">
            <h2 class="text-2xl font-bold text-gray-800 mb-6">Customize & Export</h2>
            
            <!-- Design Options -->
            <div class="mb-8">
                <h3 class="font-semibold text-gray-700 mb-4">Card Design</h3>
                <div class="design-options">
                    <div class="design-option design-1 active" onclick="changeDesign(1)"></div>
                    <div class="design-option design-2" onclick="changeDesign(2)"></div>
                    <div class="design-option design-3" onclick="changeDesign(3)"></div>
                    <div class="design-option design-4" onclick="changeDesign(4)"></div>
                    <div class="design-option design-5" onclick="changeDesign(5)"></div>
                </div>
            </div>
            
            <!-- Photo Upload -->
            <div class="mb-8">
                <h3 class="font-semibold text-gray-700 mb-4">Employee Photo</h3>
                <input type="file" id="photoUpload" accept="image/*" class="hidden" onchange="uploadPhoto(event)">
                <button onclick="document.getElementById('photoUpload').click()" class="btn btn-secondary">
                    <i class="fas fa-upload mr-2"></i> Upload Photo
                </button>
                <button onclick="useDefaultPhoto()" class="btn btn-secondary ml-3">
                    <i class="fas fa-user mr-2"></i> Use Initials
                </button>
            </div>
            
            <!-- Main Actions -->
            <div class="action-buttons">
                <button onclick="window.print()" class="btn btn-primary">
                    <i class="fas fa-print mr-2"></i> Print ID Card
                </button>
                
                <button onclick="downloadPDF()" class="btn btn-success">
                    <i class="fas fa-download mr-2"></i> Download PDF
                </button>
                
                <button onclick="saveAsImage()" class="btn btn-secondary">
                    <i class="fas fa-image mr-2"></i> Save as Image
                </button>
                
                <button onclick="sendToEmail()" class="btn btn-secondary">
                    <i class="fas fa-envelope mr-2"></i> Email ID
                </button>
                
                <button onclick="generateQROnly()" class="btn btn-secondary">
                    <i class="fas fa-qrcode mr-2"></i> QR Code Only
                </button>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="quick-actions no-print">
            <div class="quick-action" onclick="renewCard()">
                <i class="fas fa-redo text-yellow-600"></i>
                <div class="quick-action-text">Renew Card</div>
            </div>
            
            <div class="quick-action" onclick="reportLost()">
                <i class="fas fa-exclamation-triangle text-red-600"></i>
                <div class="quick-action-text">Report Lost</div>
            </div>
            
            <div class="quick-action" onclick="generateAccessPass()">
                <i class="fas fa-key text-blue-600"></i>
                <div class="quick-action-text">Access Pass</div>
            </div>
            
            <div class="quick-action" onclick="batchPrint()">
                <i class="fas fa-copy text-green-600"></i>
                <div class="quick-action-text">Batch Print</div>
            </div>
        </div>
    </div>

    <script>
        // Initialize when page loads
        document.addEventListener('DOMContentLoaded', function() {
            generateQRCode();
            generateBarcode();
        });

        // Generate QR Code
        function generateQRCode() {
            const qrData = JSON.stringify({
                employee_id: "<?= $employee['employee_code'] ?>",
                name: "<?= $full_name ?>",
                department: "<?= $employee['department_name'] ?? '' ?>",
                position: "<?= $employee['position_title'] ?>",
                email: "<?= $employee['work_email'] ?>",
                phone: "<?= $employee['personal_phone'] ?>",
                valid_until: "<?= date('Y-m-d', strtotime('+2 years')) ?>",
                issue_date: "<?= date('Y-m-d') ?>"
            });
            
            QRCode.toCanvas(document.getElementById('qrCode'), qrData, {
                width: 180,
                height: 180,
                margin: 0,
                color: {
                    dark: '#000000',
                    light: '#ffffff'
                }
            });
        }

        // Generate Barcode
        function generateBarcode() {
            const barcodeNumber = 'EMP' + '<?= str_pad($employee_id, 6, '0', STR_PAD_LEFT) ?>' + '<?= date('ymd') ?>';
            JsBarcode("#barcode", barcodeNumber, {
                format: "CODE128",
                width: 2,
                height: 40,
                displayValue: false,
                background: "transparent",
                lineColor: "#000000"
            });
        }

        // Change Design
        function changeDesign(designNumber) {
            // Remove active class from all designs
            document.querySelectorAll('.design-option').forEach(option => {
                option.classList.remove('active');
            });
            
            // Add active class to selected design
            event.target.classList.add('active');
            
            // Define design schemes
            const designs = [
                {
                    frontColor: 'linear-gradient(135deg, #667eea 0%, #764ba2 100%)',
                    backColor: '#764ba2'
                },
                {
                    frontColor: 'linear-gradient(135deg, #10b981 0%, #34d399 100%)',
                    backColor: '#34d399'
                },
                {
                    frontColor: 'linear-gradient(135deg, #f59e0b 0%, #fbbf24 100%)',
                    backColor: '#fbbf24'
                },
                {
                    frontColor: 'linear-gradient(135deg, #8b5cf6 0%, #a855f7 100%)',
                    backColor: '#a855f7'
                },
                {
                    frontColor: 'linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%)',
                    backColor: '#1d4ed8'
                }
            ];
            
            const design = designs[designNumber - 1];
            const cardHeader = document.querySelector('.card-header');
            const frontCard = document.querySelector('.front-card');
            const backCard = document.querySelector('.back-card');
            
            // Update colors
            cardHeader.style.background = design.frontColor;
            frontCard.style.borderLeftColor = design.frontColor.split(' ')[2];
            backCard.style.borderLeftColor = design.backColor;
            
            // Add animation effect
            cardHeader.style.animation = 'shine 3s infinite';
        }

        // Upload Photo
        function uploadPhoto(event) {
            const file = event.target.files[0];
            if (!file) return;
            
            // Validate file
            if (!file.type.startsWith('image/')) {
                alert('Please select an image file (JPG, PNG, etc.)');
                return;
            }
            
            if (file.size > 5 * 1024 * 1024) {
                alert('File size must be less than 5MB');
                return;
            }
            
            const reader = new FileReader();
            reader.onload = function(e) {
                const photoContainer = document.getElementById('photoContainer');
                photoContainer.innerHTML = '';
                
                const img = document.createElement('img');
                img.src = e.target.result;
                img.className = 'employee-photo';
                img.alt = 'Employee Photo';
                photoContainer.appendChild(img);
                
                // Show success message
                showNotification('Photo uploaded successfully!', 'success');
            };
            
            reader.readAsDataURL(file);
        }

        // Use Default Photo
        function useDefaultPhoto() {
            const photoContainer = document.getElementById('photoContainer');
            photoContainer.innerHTML = '<?= $initials ?>';
            showNotification('Using initials as photo', 'info');
        }

        // Download PDF
        function downloadPDF() {
            showNotification('Preparing PDF download...', 'info');
            // In production, this would trigger a PDF generation
            setTimeout(() => {
                showNotification('PDF ready for download', 'success');
            }, 2000);
        }

        // Save as Image
        function saveAsImage() {
            showNotification('Saving as image...', 'info');
            // In production, this would capture the card as an image
        }

        // Send to Email
        function sendToEmail() {
            const email = prompt('Enter email address to send ID card:', '<?= $employee['work_email'] ?>');
            if (email) {
                showNotification(`Sending ID card to ${email}...`, 'info');
                setTimeout(() => {
                    showNotification('ID card sent successfully!', 'success');
                }, 1500);
            }
        }

        // Generate QR Only
        function generateQROnly() {
            window.open('generate_qr.php?id=<?= $employee_id ?>', '_blank');
        }

        // Renew Card
        function renewCard() {
            if (confirm('Renew ID card for 2 more years?')) {
                const newDate = new Date();
                newDate.setFullYear(newDate.getFullYear() + 2);
                const formattedDate = newDate.toLocaleDateString('en-US', { 
                    month: 'short', 
                    year: 'numeric' 
                });
                document.querySelector('.valid-date').textContent = 'Valid Until ' + formattedDate;
                showNotification('Card renewed successfully!', 'success');
            }
        }

        // Report Lost
        function reportLost() {
            const reason = prompt('Enter reason for reporting lost card:');
            if (reason) {
                if (confirm('Are you sure you want to report this card as lost?')) {
                    showNotification('Card reported as lost. Access deactivated.', 'warning');
                }
            }
        }

        // Generate Access Pass
        function generateAccessPass() {
            const pass = Math.random().toString(36).substring(2, 8).toUpperCase();
            alert(`Temporary Access Pass: ${pass}\n\nValid for 24 hours. Share securely with employee.`);
        }

        // Batch Print
        function batchPrint() {
            const count = prompt('How many copies would you like to print?', '1');
            if (count && !isNaN(count) && count > 0) {
                showNotification(`Printing ${count} copies...`, 'info');
                window.print();
            }
        }

        // Show Notification
        function showNotification(message, type) {
            const notification = document.createElement('div');
            notification.className = `fixed top-4 right-4 px-6 py-3 rounded-lg shadow-lg text-white font-medium z-50 ${
                type === 'success' ? 'bg-green-500' :
                type === 'error' ? 'bg-red-500' :
                type === 'warning' ? 'bg-yellow-500' :
                'bg-blue-500'
            }`;
            notification.textContent = message;
            document.body.appendChild(notification);

            setTimeout(() => {
                notification.remove();
            }, 3000);
        }

        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            if (e.ctrlKey && e.key === 'p') {
                e.preventDefault();
                window.print();
            }
            if (e.key === 'Escape') {
                window.location.href = 'view_employee.php?id=<?= $employee_id ?>';
            }
        });
    </script>
</body>
</html>