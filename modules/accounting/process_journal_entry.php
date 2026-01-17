<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';

$user_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Get form data
    $entry_date = $_POST['entry_date'];
    $description = $_POST['description'];
    $reference_number = $_POST['reference_number'] ?: 'JRNL-' . date('Ymd-His');
    $account_ids = $_POST['account_id'] ?? [];
    $debits = $_POST['debit'] ?? [];
    $credits = $_POST['credit'] ?? [];

    // Validate
    if (empty($account_ids) || count($account_ids) < 2) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'A journal entry must have at least 2 lines'];
        header("Location: general_ledger.php");
        exit;
    }

    // Calculate totals
    $total_debit = 0;
    $total_credit = 0;

    for ($i = 0; $i < count($account_ids); $i++) {
        $total_debit += floatval($debits[$i] ?? 0);
        $total_credit += floatval($credits[$i] ?? 0);

        // Validate each line
        $debit = floatval($debits[$i] ?? 0);
        $credit = floatval($credits[$i] ?? 0);

        if ($debit > 0 && $credit > 0) {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'Each line must have either debit OR credit, not both'];
            header("Location: general_ledger.php");
            exit;
        }

        if ($debit == 0 && $credit == 0) {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'Each line must have either a debit or credit amount'];
            header("Location: general_ledger.php");
            exit;
        }
    }

    // Check if debits equal credits
    if (abs($total_debit - $total_credit) > 0.01) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Total debits must equal total credits'];
        header("Location: general_ledger.php");
        exit;
    }

    // Start transaction
    $conn->begin_transaction();

    try {
        // Create journal entry
        $journal_sql = "INSERT INTO journal_entries (date, description, reference_number, created_by_user_id) 
                        VALUES (?, ?, ?, ?)";
        $journal_stmt = $conn->prepare($journal_sql);
        $journal_stmt->bind_param("sssi", $entry_date, $description, $reference_number, $user_id);

        if (!$journal_stmt->execute()) {
            throw new Exception("Failed to create journal entry: " . $journal_stmt->error);
        }

        $journal_entry_id = $conn->insert_id;

        // Create journal entry lines
        $line_sql = "INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit) 
                     VALUES (?, ?, ?, ?)";
        $line_stmt = $conn->prepare($line_sql);

        // Also update general_ledger table
        $gl_sql = "INSERT INTO general_ledger (user_id, transaction_date, account_id, description, debit, credit) 
                   VALUES (?, ?, ?, ?, ?, ?)";
        $gl_stmt = $conn->prepare($gl_sql);

        for ($i = 0; $i < count($account_ids); $i++) {
            $account_id = intval($account_ids[$i]);
            $debit = floatval($debits[$i] ?? 0);
            $credit = floatval($credits[$i] ?? 0);

            // Add to journal entry lines
            $line_stmt->bind_param("iidd", $journal_entry_id, $account_id, $debit, $credit);
            if (!$line_stmt->execute()) {
                throw new Exception("Failed to create journal line: " . $line_stmt->error);
            }

            // Add to general ledger
            $gl_description = $description . " (Ref: " . $reference_number . ")";
            $gl_stmt->bind_param("isisd", $user_id, $entry_date, $account_id, $gl_description, $debit, $credit);
            if (!$gl_stmt->execute()) {
                throw new Exception("Failed to update general ledger: " . $gl_stmt->error);
            }
        }

        // Commit transaction
        $conn->commit();

        $_SESSION['message'] = ['type' => 'success', 'text' => 'Journal entry posted successfully'];

    } catch (Exception $e) {
        // Rollback transaction on error
        $conn->rollback();
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Error: ' . $e->getMessage()];
    }

    // Close statements
    if (isset($journal_stmt))
        $journal_stmt->close();
    if (isset($line_stmt))
        $line_stmt->close();
    if (isset($gl_stmt))
        $gl_stmt->close();
}

header("Location: general_ledger.php");
exit;
?>