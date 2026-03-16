<?php
// quotation_functions.php

function generateQuotationNumber($conn, $user_id)
{
    $year = date('Y');
    $month = date('m');

    $sql = "SELECT COUNT(*) as count FROM quotations 
            WHERE YEAR(created_at) = ? AND MONTH(created_at) = ? 
            AND created_by = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iii", $year, $month, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();

    $count = $row['count'] + 1;
    $number = sprintf('QTN-%s%s-%04d', $year, $month, $count);

    $stmt->close();
    return $number;
}

function calculateQuotationTotals($items)
{
    $subtotal = 0;
    $discount_amount = 0;
    $tax_amount = 0;

    foreach ($items as $item) {
        $quantity = (float) ($item['quantity'] ?? 0);
        $unit_price = (float) ($item['unit_price'] ?? 0);
        $discount_rate = (float) ($item['discount_rate'] ?? 0);
        $tax_rate = (float) ($item['tax_rate'] ?? 0);

        $line_total = $quantity * $unit_price;
        $line_discount = ($discount_rate / 100) * $line_total;
        $line_total_after_discount = $line_total - $line_discount;
        $line_tax = ($tax_rate / 100) * $line_total_after_discount;

        $subtotal += $line_total;
        $discount_amount += $line_discount;
        $tax_amount += $line_tax;
    }

    $total_amount = $subtotal - $discount_amount + $tax_amount;

    return [
        'subtotal' => $subtotal,
        'discount_amount' => $discount_amount,
        'tax_amount' => $tax_amount,
        'total_amount' => $total_amount
    ];
}

// Add these functions to quotation_functions.php
function getStatusColor($status)
{
    $colors = [
        'Draft' => 'bg-gray-100 text-gray-800',
        'Sent' => 'bg-blue-100 text-blue-800',
        'Viewed' => 'bg-purple-100 text-purple-800',
        'Accepted' => 'bg-green-100 text-green-800',
        'Rejected' => 'bg-red-100 text-red-800',
        'Expired' => 'bg-orange-100 text-orange-800'
    ];
    return $colors[$status] ?? 'bg-gray-100 text-gray-800';
}

function getStatusIcon($status)
{
    $icons = [
        'Draft' => 'fa-edit',
        'Sent' => 'fa-paper-plane',
        'Viewed' => 'fa-eye',
        'Accepted' => 'fa-check-circle',
        'Rejected' => 'fa-times-circle',
        'Expired' => 'fa-calendar-times'
    ];
    return $icons[$status] ?? 'fa-file';
}

function daysUntilExpiry($expiry_date)
{
    $expiry = new DateTime($expiry_date);
    $today = new DateTime();
    return (int) $today->diff($expiry)->format('%r%a');
}

function canConvertToInvoice($status)
{
    return in_array($status, ['Accepted', 'Sent', 'Viewed']);
}

function formatFileSize($bytes)
{
    if ($bytes == 0)
        return "0 Bytes";
    $k = 1024;
    $sizes = ["Bytes", "KB", "MB", "GB"];
    $i = floor(log($bytes) / log($k));
    return number_format($bytes / pow($k, $i), 2) . " " . $sizes[$i];
}

// Function to get all quotations for a user
function getUserQuotations($conn, $user_id, $status = null, $limit = 50)
{
    $sql = "SELECT q.*, c.customer_name, c.customer_code 
            FROM quotations q 
            LEFT JOIN customers c ON q.customer_id = c.id 
            WHERE q.created_by = ?";

    if ($status) {
        $sql .= " AND q.status = ?";
    }

    $sql .= " ORDER BY q.created_at DESC LIMIT ?";

    $stmt = $conn->prepare($sql);

    if ($status) {
        $stmt->bind_param("ssi", $user_id, $status, $limit);
    } else {
        $stmt->bind_param("si", $user_id, $limit);
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $quotations = [];

    while ($row = $result->fetch_assoc()) {
        $quotations[] = $row;
    }

    $stmt->close();
    return $quotations;
}
?>