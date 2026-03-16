<?php
/**
 * Journal Validation Functions
 */

function validateJournalData($data) {
    $errors = [];
    
    // Required fields
    $required = ['entry_date', 'journal_type', 'description'];
    foreach ($required as $field) {
        if (empty($data[$field])) {
            $errors[$field] = "This field is required";
        }
    }
    
    // Date validation
    if (!empty($data['entry_date']) && !strtotime($data['entry_date'])) {
        $errors['entry_date'] = "Invalid date format";
    }
    
    // Validate lines
    if (empty($data['lines']) || !is_array($data['lines'])) {
        $errors['lines'] = "At least one journal line is required";
    }
    
    return $errors;
}

function validateJournalLine($line) {
    $errors = [];
    
    if (empty($line['account_id'])) {
        $errors['account_id'] = "Account is required";
    }
    
    $debit = floatval($line['debit'] ?? 0);
    $credit = floatval($line['credit'] ?? 0);
    
    if ($debit < 0 || $credit < 0) {
        $errors['amount'] = "Amount cannot be negative";
    }
    
    if ($debit == 0 && $credit == 0) {
        $errors['amount'] = "Amount cannot be zero";
    }
    
    if ($debit > 0 && $credit > 0) {
        $errors['amount'] = "Cannot have both debit and credit";
    }
    
    return $errors;
}

function calculateJournalTotals($lines) {
    $total_debit = 0;
    $total_credit = 0;
    
    foreach ($lines as $line) {
        $total_debit += floatval($line['debit'] ?? 0);
        $total_credit += floatval($line['credit'] ?? 0);
    }
    
    return [
        'total_debit' => $total_debit,
        'total_credit' => $total_credit,
        'is_balanced' => abs($total_debit - $total_credit) < 0.01
    ];
}
?>