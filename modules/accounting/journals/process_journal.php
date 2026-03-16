<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../auth/login.php");
    exit;
}

require_once '../../../includes/db_connect.php';
require_once 'includes/journal_functions.php';

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'] ?? 'guest';

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $conn->begin_transaction();

    try {
        // Get form data
        $entry_date = $_POST['entry_date'] ?? date('Y-m-d');
        $journal_type = $_POST['journal_type'] ?? 'General';
        $reference = $_POST['reference'] ?? generateJournalReference($conn, $user_id);
        $description = $_POST['description'] ?? '';
        $save_as_draft = isset($_POST['save_as_draft']);
        $action = $_POST['action'] ?? 'save';

        // Parse lines data
        $lines_data = json_decode($_POST['lines_data'] ?? '[]', true);

        // Validate journal
        $validation = validateJournalEntry($lines_data);

        if (!$validation['is_valid']) {
            throw new Exception("Validation failed: " . implode(", ", $validation['errors']));
        }

        // Insert journal entry
        $sql = "INSERT INTO journal_entries (entry_date, journal_type, reference, description, 
                total_debit, total_credit, created_by, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";

        $status = $save_as_draft ? 'Draft' : 'Posted';

        $stmt = $conn->prepare($sql);
        $stmt->bind_param(
            "ssssddss",
            $entry_date,
            $journal_type,
            $reference,
            $description,
            $validation['total_debit'],
            $validation['total_credit'],
            $user_id,
            $status
        );

        if (!$stmt->execute()) {
            throw new Exception("Failed to create journal entry: " . $stmt->error);
        }

        $journal_id = $stmt->insert_id;

        // Insert journal lines
        $line_order = 0;
        foreach ($lines_data as $line) {
            $line_order++;
            $sql = "INSERT INTO journal_lines (journal_entry_id, account_id, debit, credit, memo, line_order)
                    VALUES (?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param(
                "iiddsi",
                $journal_id,
                $line['account_id'],
                $line['debit'],
                $line['credit'],
                $line['memo'],
                $line_order
            );
            $stmt->execute();
        }

        // If posting immediately, post to GL
        if ($status === 'Posted') {
            if (!postJournalToGL($conn, $journal_id, $user_id)) {
                throw new Exception("Failed to post journal to GL");
            }
        }

        $conn->commit();

        // Redirect based on action
        if ($save_as_draft) {
            $_SESSION['message'] = ['type' => 'success', 'text' => 'Journal saved as draft'];
            header("Location: edit_journal.php?id=" . $journal_id);
        } else {
            $_SESSION['message'] = ['type' => 'success', 'text' => 'Journal posted successfully'];
            header("Location: view_journal.php?id=" . $journal_id);
        }
        exit;

    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['message'] = ['type' => 'error', 'text' => $e->getMessage()];
        header("Location: create_journal.php");
        exit;
    }
} else {
    header("Location: create_journal.php");
    exit;
}
?>