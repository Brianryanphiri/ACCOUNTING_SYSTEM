<?php
if (session_status() === PHP_SESSION_NONE)
    session_start();
if (!isset($_SESSION['user_id'])) {
    require_once __DIR__ . '/../../../includes/config.php';
    header("Location: " . BASE_URL . "auth/login.php");
    exit;
}

require_once __DIR__ . '/../../../includes/db_connect.php';
require_once __DIR__ . '/includes/journal_functions.php';

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'] ?? 'guest';

// Validate CSRF token function
function validateCsrfToken($token)
{
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Invalid security token. Please try again.'];
        require_once __DIR__ . '/../../../includes/config.php';
        header("Location: " . BASE_URL . "modules/accounting/journals/create_journal.php");
        exit;
    }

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

        // Insert journal entry with user_id in created_by field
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

        // Insert journal lines - they will be linked via journal_entry_id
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
            if (!$stmt->execute()) {
                throw new Exception("Failed to insert journal line: " . $stmt->error);
            }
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
            require_once __DIR__ . '/../../../includes/config.php';
            header("Location: " . BASE_URL . "modules/accounting/journals/edit_journal.php?id=" . $journal_id);
        } else {
            $_SESSION['message'] = ['type' => 'success', 'text' => 'Journal posted successfully'];
            require_once __DIR__ . '/../../../includes/config.php';
            header("Location: " . BASE_URL . "modules/accounting/journals/view_journal.php?id=" . $journal_id);
        }
        exit;

    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['message'] = ['type' => 'error', 'text' => $e->getMessage()];
        require_once __DIR__ . '/../../../includes/config.php';
        header("Location: " . BASE_URL . "modules/accounting/journals/create_journal.php");
        exit;
    }
} else {
    require_once __DIR__ . '/../../../includes/config.php';
    header("Location: " . BASE_URL . "modules/accounting/journals/create_journal.php");
    exit;
}
?>