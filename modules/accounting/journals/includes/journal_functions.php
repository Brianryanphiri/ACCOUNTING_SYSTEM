<?php
/**
 * Journal Helper Functions
 */

function generateJournalReference($conn, $user_id)
{
    $year = date('Y');
    $month = date('m');

    $sql = "SELECT COUNT(*) as count FROM journal_entries 
            WHERE created_by = ? AND YEAR(created_at) = ? AND MONTH(created_at) = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iii", $user_id, $year, $month);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();

    $count = $row['count'] + 1;
    return sprintf("JE-%s%s-%04d", $year, $month, $count);
}

function validateJournalEntry($lines)
{
    $total_debit = 0;
    $total_credit = 0;
    $errors = [];

    if (count($lines) < 2) {
        $errors[] = "At least two journal lines are required";
    }

    foreach ($lines as $index => $line) {
        if (!isset($line['account_id']) || empty($line['account_id'])) {
            $errors[] = "Line " . ($index + 1) . ": Account is required";
        }

        $debit = floatval($line['debit'] ?? 0);
        $credit = floatval($line['credit'] ?? 0);

        if ($debit < 0 || $credit < 0) {
            $errors[] = "Line " . ($index + 1) . ": Amounts cannot be negative";
        }

        if ($debit > 0 && $credit > 0) {
            $errors[] = "Line " . ($index + 1) . ": Cannot have both debit and credit";
        }

        if ($debit == 0 && $credit == 0) {
            $errors[] = "Line " . ($index + 1) . ": Amount cannot be zero";
        }

        $total_debit += $debit;
        $total_credit += $credit;
    }

    if (abs($total_debit - $total_credit) > 0.01) { // Allow small rounding differences
        $errors[] = "Debits (MWK " . number_format($total_debit, 2) .
            ") must equal Credits (MWK " . number_format($total_credit, 2) . ")";
    }

    return [
        'is_valid' => empty($errors),
        'errors' => $errors,
        'total_debit' => $total_debit,
        'total_credit' => $total_credit
    ];
}

function postJournalToGL($conn, $journal_id, $user_id)
{
    // Begin transaction
    $conn->begin_transaction();

    try {
        // Get journal details
        $sql = "SELECT * FROM journal_entries WHERE id = ? AND status = 'Draft'";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $journal_id);
        $stmt->execute();
        $journal = $stmt->get_result()->fetch_assoc();

        if (!$journal) {
            throw new Exception("Journal not found or already posted");
        }

        // Get journal lines
        $sql = "SELECT * FROM journal_lines WHERE journal_entry_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $journal_id);
        $stmt->execute();
        $lines = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        // Validate before posting
        $validation = validateJournalEntry($lines);
        if (!$validation['is_valid']) {
            throw new Exception("Journal validation failed: " . implode(", ", $validation['errors']));
        }

        // Post each line to GL
        foreach ($lines as $line) {
            $sql = "INSERT INTO gl_entries (transaction_date, account_id, debit, credit, 
                    balance, journal_entry_id, description, reference, source_module)
                    VALUES (?, ?, ?, ?, 0, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);

            // Calculate running balance (you might want to get current balance first)
            $stmt->bind_param(
                "siddisss",
                $journal['entry_date'],
                $line['account_id'],
                $line['debit'],
                $line['credit'],
                $journal_id,
                $line['memo'],
                $journal['reference'],
                'journal'
            );
            $stmt->execute();

            // Update account balance (if you have account_balances table)
            updateAccountBalance($conn, $line['account_id'], $line['debit'], $line['credit']);
        }

        // Update journal status
        $sql = "UPDATE journal_entries SET status = 'Posted', posted_by = ?, posted_at = NOW() 
                WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ii", $user_id, $journal_id);
        $stmt->execute();

        // Commit transaction
        $conn->commit();
        return true;

    } catch (Exception $e) {
        $conn->rollback();
        error_log("Journal posting failed: " . $e->getMessage());
        return false;
    }
}

function updateAccountBalance($conn, $account_id, $debit, $credit)
{
    // Update or create account balance record
    $sql = "INSERT INTO account_balances (account_id, balance, updated_at) 
            VALUES (?, ?, NOW())
            ON DUPLICATE KEY UPDATE 
            balance = balance + ? - ?,
            updated_at = NOW()";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iddd", $account_id, $debit, $debit, $credit);
    $stmt->execute();
}

function getJournalTypeOptions()
{
    return [
        'General' => 'General Journal',
        'Sales' => 'Sales Journal',
        'Purchase' => 'Purchase Journal',
        'Payment' => 'Payments Journal',
        'Receipt' => 'Receipts Journal',
        'Adjustment' => 'Adjusting Journal',
        'Opening' => 'Opening Balance',
        'Reversal' => 'Reversing Entry'
    ];
}

function getAccountSelectOptions($conn, $user_id)
{
    $sql = "SELECT id, account_number, account_name, account_type, normal_balance 
            FROM chart_of_accounts 
            WHERE user_id = ? AND is_active = 1 
            ORDER BY account_type, account_number";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $options = [];
    while ($row = $result->fetch_assoc()) {
        $options[] = $row;
    }
    return $options;
}
?>