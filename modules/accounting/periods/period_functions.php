<?php
/**
 * Accounting Period Helper Functions
 */

/**
 * Check if posting is allowed for a specific period
 */
function isPostingAllowed($conn, $period_id, $user_id)
{
    $sql = "SELECT status FROM accounting_periods WHERE id = ? AND user_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $period_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($row = $result->fetch_assoc()) {
        return $row['status'] === 'Open';
    }

    return false;
}

/**
 * Get current accounting period for user
 */
function getCurrentAccountingPeriod($conn, $user_id)
{
    $sql = "SELECT * FROM accounting_periods WHERE user_id = ? AND is_current = 1 LIMIT 1";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    return $result->fetch_assoc();
}

/**
 * Get accounting period by date
 */
function getAccountingPeriodByDate($conn, $date, $user_id)
{
    $sql = "SELECT * FROM accounting_periods WHERE user_id = ? AND ? BETWEEN start_date AND end_date LIMIT 1";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("is", $user_id, $date);
    $stmt->execute();
    $result = $stmt->get_result();

    return $result->fetch_assoc();
}

/**
 * Validate journal entry date against accounting periods
 */
function validateJournalEntryDate($conn, $date, $user_id)
{
    $period = getAccountingPeriodByDate($conn, $date, $user_id);

    if (!$period) {
        return ['allowed' => false, 'message' => 'No accounting period found for this date'];
    }

    if ($period['status'] !== 'Open') {
        return ['allowed' => false, 'message' => 'Accounting period is closed or locked'];
    }

    return ['allowed' => true, 'period_id' => $period['id']];
}

/**
 * Get period statistics
 */
function getPeriodStatistics($conn, $user_id)
{
    $sql = "SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'Open' THEN 1 ELSE 0 END) as open_count,
        SUM(CASE WHEN status = 'Closed' THEN 1 ELSE 0 END) as closed_count,
        SUM(CASE WHEN status = 'Locked' THEN 1 ELSE 0 END) as locked_count,
        SUM(CASE WHEN is_current = 1 THEN 1 ELSE 0 END) as current_count
        FROM accounting_periods WHERE user_id = ?";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    return $result->fetch_assoc();
}

/**
 * Generate period closing report
 */
function generatePeriodClosingReport($conn, $period_id, $user_id)
{
    $sql = "SELECT 
        COUNT(*) as total_journals,
        SUM(CASE WHEN je.status = 'Posted' THEN 1 ELSE 0 END) as posted_journals,
        COUNT(DISTINCT je.entry_date) as days_with_activity,
        MIN(je.entry_date) as first_entry_date,
        MAX(je.entry_date) as last_entry_date
        FROM journal_entries je
        INNER JOIN accounting_periods ap ON je.entry_date BETWEEN ap.start_date AND ap.end_date
        WHERE ap.id = ? AND ap.user_id = ?";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $period_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    return $result->fetch_assoc();
}

/**
 * Check if period can be closed
 */
function canClosePeriod($conn, $period_id, $user_id)
{
    // Check if period exists and is open
    $sql = "SELECT status FROM accounting_periods WHERE id = ? AND user_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $period_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $period = $result->fetch_assoc();
    if (!$period || $period['status'] !== 'Open') {
        return false;
    }

    // Check if there are any open items (optional - you can expand this)
    // For now, just check if period is open
    return true;
}
?>