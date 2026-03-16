<?php
/**
 * Fixed Assets Helper Functions
 */

require_once '../../../includes/db_connect.php';

class FixedAssets
{

    /**
     * Calculate depreciation using straight-line method
     */
    public static function calculateStraightLineDepreciation($cost, $salvage, $usefulLife)
    {
        if ($usefulLife <= 0)
            return 0;
        return ($cost - $salvage) / $usefulLife;
    }

    /**
     * Calculate depreciation using reducing balance method
     */
    public static function calculateReducingBalanceDepreciation($bookValue, $rate)
    {
        return $bookValue * ($rate / 100);
    }

    /**
     * Generate asset code
     */
    public static function generateAssetCode($categoryCode, $userId)
    {
        $year = date('Y');
        $prefix = "ASSET-{$categoryCode}-{$year}-";

        global $conn;
        $sql = "SELECT COUNT(*) as count FROM fixed_assets 
                WHERE user_id = ? AND asset_code LIKE ?";
        $stmt = $conn->prepare($sql);
        $likePattern = $prefix . '%';
        $stmt->bind_param("is", $userId, $likePattern);
        $stmt->execute();
        $stmt->bind_result($count);
        $stmt->fetch();
        $stmt->close();

        $sequence = str_pad($count + 1, 4, '0', STR_PAD_LEFT);
        return $prefix . $sequence;
    }

    /**
     * Generate QR code for asset
     */
    public static function generateAssetQR($assetId, $assetCode, $assetName)
    {
        $data = [
            'asset_id' => $assetId,
            'asset_code' => $assetCode,
            'asset_name' => $assetName,
            'company' => 'AccuFlow',
            'timestamp' => time()
        ];

        $qrData = json_encode($data);
        $qrCode = base64_encode($qrData);

        // Save QR image (requires QR code library)
        // This is a simplified version
        $qrImagePath = "../assets/qr_codes/asset_{$assetId}.png";

        return [
            'qr_code' => $qrCode,
            'qr_image_path' => $qrImagePath
        ];
    }

    /**
     * Post depreciation journal entry
     */
    public static function postDepreciationJournal($assetId, $amount, $periodMonth, $periodYear, $userId)
    {
        global $conn;

        // Get asset details
        $sql = "SELECT a.*, c.asset_account_id, c.accum_depr_account_id, c.depr_expense_account_id
                FROM fixed_assets a
                LEFT JOIN asset_categories c ON a.category_id = c.id
                WHERE a.id = ? AND a.user_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ii", $assetId, $userId);
        $stmt->execute();
        $asset = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$asset) {
            return false;
        }

        // Create journal entry
        $reference = "DEP-{$asset['asset_code']}-" . date('Ym');
        $description = "Monthly depreciation for {$asset['asset_name']} - {$periodMonth}/{$periodYear}";

        // Start transaction
        $conn->begin_transaction();

        try {
            // Insert journal entry
            $sql = "INSERT INTO journal_entries (entry_date, journal_type, reference, description, status, total_debit, total_credit, created_by) 
                    VALUES (CURDATE(), 'General', ?, ?, 'Posted', ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ssddi", $reference, $description, $amount, $amount, $userId);
            $stmt->execute();
            $journalId = $conn->insert_id;
            $stmt->close();

            // Insert journal lines (Depreciation Expense)
            $sql = "INSERT INTO journal_lines (journal_entry_id, account_id, debit, credit, memo, line_order) 
                    VALUES (?, ?, ?, ?, ?, 1)";
            $stmt = $conn->prepare($sql);
            $debit = $amount;
            $credit = 0;
            $memo = "Depreciation expense";
            $stmt->bind_param("iidds", $journalId, $asset['depr_expense_account_id'], $debit, $credit, $memo);
            $stmt->execute();
            $stmt->close();

            // Insert journal lines (Accumulated Depreciation)
            $sql = "INSERT INTO journal_lines (journal_entry_id, account_id, debit, credit, memo, line_order) 
                    VALUES (?, ?, ?, ?, ?, 2)";
            $stmt = $conn->prepare($sql);
            $debit = 0;
            $credit = $amount;
            $memo = "Accumulated depreciation";
            $stmt->bind_param("iidds", $journalId, $asset['accum_depr_account_id'], $debit, $credit, $memo);
            $stmt->execute();
            $stmt->close();

            // Update accumulated depreciation
            $sql = "UPDATE fixed_assets 
                    SET accumulated_depreciation = accumulated_depreciation + ?,
                    updated_at = NOW()
                    WHERE id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("di", $amount, $assetId);
            $stmt->execute();
            $stmt->close();

            // Check if fully depreciated
            $bookValue = $asset['purchase_cost'] - ($asset['accumulated_depreciation'] + $amount);
            if ($bookValue <= $asset['salvage_value']) {
                $sql = "UPDATE fixed_assets 
                        SET is_fully_depreciated = 1,
                        updated_at = NOW()
                        WHERE id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("i", $assetId);
                $stmt->execute();
                $stmt->close();
            }

            $conn->commit();
            return $journalId;

        } catch (Exception $e) {
            $conn->rollback();
            error_log("Depreciation posting failed: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Calculate asset net book value
     */
    public static function calculateNetBookValue($assetId)
    {
        global $conn;

        $sql = "SELECT purchase_cost, accumulated_depreciation 
                FROM fixed_assets WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $assetId);
        $stmt->execute();
        $stmt->bind_result($cost, $depreciation);
        $stmt->fetch();
        $stmt->close();

        return $cost - $depreciation;
    }

    /**
     * Get depreciation schedule for asset
     */
    public static function getDepreciationSchedule($assetId)
    {
        global $conn;

        $schedule = [];
        $sql = "SELECT * FROM asset_depreciation_schedule 
                WHERE asset_id = ? 
                ORDER BY period_date ASC";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $assetId);
        $stmt->execute();
        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $schedule[] = $row;
        }
        $stmt->close();

        return $schedule;
    }

    /**
     * Create depreciation schedule for new asset
     */
    public static function createDepreciationSchedule($assetId)
    {
        global $conn;

        // Get asset details
        $sql = "SELECT * FROM fixed_assets WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $assetId);
        $stmt->execute();
        $asset = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$asset) {
            return false;
        }

        $startDate = new DateTime($asset['capitalization_date']);
        $usefulLifeMonths = $asset['useful_life_years'] * 12;
        $cost = $asset['purchase_cost'];
        $salvage = $asset['salvage_value'];
        $method = $asset['depreciation_method'];
        $rate = $asset['depreciation_rate'];

        $bookValue = $cost;
        $accumulatedDepreciation = 0;

        $conn->begin_transaction();

        try {
            for ($i = 1; $i <= $usefulLifeMonths; $i++) {
                $periodDate = clone $startDate;
                $periodDate->modify("+{$i} months");

                // Calculate depreciation based on method
                switch ($method) {
                    case 'straight_line':
                        $depreciation = ($cost - $salvage) / $usefulLifeMonths;
                        break;

                    case 'reducing_balance':
                        $depreciation = $bookValue * ($rate / 100 / 12);
                        break;

                    case 'double_declining':
                        $rateFactor = 2 / ($asset['useful_life_years'] * 12);
                        $depreciation = $bookValue * $rateFactor;
                        break;

                    default:
                        $depreciation = ($cost - $salvage) / $usefulLifeMonths;
                }

                // Ensure we don't depreciate below salvage value
                if ($bookValue - $depreciation < $salvage) {
                    $depreciation = $bookValue - $salvage;
                }

                if ($depreciation <= 0) {
                    break;
                }

                $accumulatedDepreciation += $depreciation;
                $bookValueBefore = $bookValue;
                $bookValue -= $depreciation;

                // Insert schedule entry
                $sql = "INSERT INTO asset_depreciation_schedule 
                        (asset_id, period_date, period_type, period_number, depreciation_amount, 
                         accumulated_depreciation, book_value_before, book_value_after, is_posted) 
                        VALUES (?, ?, 'monthly', ?, ?, ?, ?, ?, 0)";
                $stmt = $conn->prepare($sql);
                $periodDateStr = $periodDate->format('Y-m-d');
                $stmt->bind_param(
                    "isidddd",
                    $assetId,
                    $periodDateStr,
                    $i,
                    $depreciation,
                    $accumulatedDepreciation,
                    $bookValueBefore,
                    $bookValue
                );
                $stmt->execute();
                $stmt->close();
            }

            $conn->commit();
            return true;

        } catch (Exception $e) {
            $conn->rollback();
            error_log("Schedule creation failed: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Process asset disposal
     */
    public static function processAssetDisposal($assetId, $disposalType, $disposalDate, $proceeds, $reason, $userId)
    {
        global $conn;

        // Get asset details
        $sql = "SELECT * FROM fixed_assets WHERE id = ? AND user_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ii", $assetId, $userId);
        $stmt->execute();
        $asset = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$asset) {
            return false;
        }

        $bookValue = $asset['purchase_cost'] - $asset['accumulated_depreciation'];
        $gainLoss = $proceeds - $bookValue;

        $conn->begin_transaction();

        try {
            // Create disposal record
            $sql = "INSERT INTO asset_disposals 
                    (asset_id, disposal_date, disposal_type, disposal_reason, proceeds, book_value_at_disposal) 
                    VALUES (?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("isssdd", $assetId, $disposalDate, $disposalType, $reason, $proceeds, $bookValue);
            $stmt->execute();
            $stmt->close();

            // Update asset status
            $sql = "UPDATE fixed_assets SET status = ?, updated_at = NOW() WHERE id = ?";
            $stmt = $conn->prepare($sql);
            $status = 'disposed';
            $stmt->bind_param("si", $status, $assetId);
            $stmt->execute();
            $stmt->close();

            // Create disposal journal entry
            if ($gainLoss != 0) {
                $reference = "DISP-{$asset['asset_code']}-" . date('Ymd');
                $description = "Asset disposal: {$asset['asset_name']}";

                $journalId = self::postDisposalJournal($asset, $proceeds, $bookValue, $gainLoss, $reference, $description, $userId);

                if ($journalId) {
                    $sql = "UPDATE asset_disposals SET journal_entry_id = ? WHERE asset_id = ?";
                    $stmt = $conn->prepare($sql);
                    $stmt->bind_param("ii", $journalId, $assetId);
                    $stmt->execute();
                    $stmt->close();
                }
            }

            $conn->commit();
            return true;

        } catch (Exception $e) {
            $conn->rollback();
            error_log("Disposal processing failed: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Post disposal journal entry
     */
    private static function postDisposalJournal($asset, $proceeds, $bookValue, $gainLoss, $reference, $description, $userId)
    {
        global $conn;

        // Get GL accounts
        $sql = "SELECT asset_account_id, accum_depr_account_id 
                FROM asset_categories WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $asset['category_id']);
        $stmt->execute();
        $stmt->bind_result($assetAccountId, $accumAccountId);
        $stmt->fetch();
        $stmt->close();

        // Determine gain/loss account
        $gainLossAccount = ($gainLoss > 0) ? 4200 : 5201; // From chart_of_accounts

        $totalAmount = max($proceeds, $bookValue);

        // Insert journal entry
        $sql = "INSERT INTO journal_entries (entry_date, journal_type, reference, description, status, total_debit, total_credit, created_by) 
                VALUES (CURDATE(), 'General', ?, ?, 'Posted', ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssddi", $reference, $description, $totalAmount, $totalAmount, $userId);
        $stmt->execute();
        $journalId = $conn->insert_id;
        $stmt->close();

        if ($proceeds > 0) {
            // Cash/Bank (Debit)
            $sql = "INSERT INTO journal_lines (journal_entry_id, account_id, debit, credit, memo, line_order) 
                    VALUES (?, 1010, ?, 0, 'Proceeds from disposal', 1)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("id", $journalId, $proceeds);
            $stmt->execute();
            $stmt->close();
        }

        // Accumulated Depreciation (Debit)
        $sql = "INSERT INTO journal_lines (journal_entry_id, account_id, debit, credit, memo, line_order) 
                VALUES (?, ?, ?, 0, 'Remove accumulated depreciation', 2)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("iid", $journalId, $accumAccountId, $asset['accumulated_depreciation']);
        $stmt->execute();
        $stmt->close();

        // Asset Account (Credit)
        $sql = "INSERT INTO journal_lines (journal_entry_id, account_id, debit, credit, memo, line_order) 
                VALUES (?, ?, 0, ?, 'Remove asset cost', 3)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("iid", $journalId, $assetAccountId, $asset['purchase_cost']);
        $stmt->execute();
        $stmt->close();

        // Gain/Loss (Credit/Debit)
        if ($gainLoss != 0) {
            $sql = "INSERT INTO journal_lines (journal_entry_id, account_id, debit, credit, memo, line_order) 
                    VALUES (?, ?, ?, ?, ?, 4)";
            $stmt = $conn->prepare($sql);
            if ($gainLoss > 0) {
                // Gain (Credit)
                $debit = 0;
                $credit = $gainLoss;
                $memo = 'Gain on disposal';
            } else {
                // Loss (Debit)
                $debit = abs($gainLoss);
                $credit = 0;
                $memo = 'Loss on disposal';
            }
            $stmt->bind_param("iidds", $journalId, $gainLossAccount, $debit, $credit, $memo);
            $stmt->execute();
            $stmt->close();
        }

        return $journalId;
    }

    /**
     * Log asset activity
     */
    public static function logActivity($assetId, $userId, $action, $description = '', $oldValues = null, $newValues = null)
    {
        global $conn;

        $sql = "INSERT INTO asset_audit_log 
                (asset_id, user_id, action, description, old_values, new_values, ip_address) 
                VALUES (?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);

        $oldJson = $oldValues ? json_encode($oldValues) : null;
        $newJson = $newValues ? json_encode($newValues) : null;
        $ip = $_SERVER['REMOTE_ADDR'];

        $stmt->bind_param("iisssss", $assetId, $userId, $action, $description, $oldJson, $newJson, $ip);
        $stmt->execute();
        $stmt->close();
    }
}
?>