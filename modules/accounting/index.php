<?php
// Redirect to chart of accounts as the main entry point
require_once __DIR__ . '/../../includes/config.php';
header("Location: " . BASE_URL . "modules/accounting/chart_of_accounts.php");
exit;
?>