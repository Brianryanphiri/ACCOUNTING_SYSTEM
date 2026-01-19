<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once '../../../includes/db_connect.php';
$user_id = $_SESSION['user_id'];

// Get parameters
$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
$pageSize = isset($_GET['pageSize']) ? (int) $_GET['pageSize'] : 10;
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';
$sortBy = isset($_GET['sortBy']) ? $_GET['sortBy'] : 'name_asc';
$customerType = isset($_GET['customerType']) ? $_GET['customerType'] : '';
$status = isset($_GET['status']) ? $_GET['status'] : '';

// Validate page size
if ($pageSize < 1 || $pageSize > 100) {
    $pageSize = 10;
}

// Calculate offset
$offset = ($page - 1) * $pageSize;

// Build WHERE clause
$whereClauses = ["user_id = ?"];
$params = [$user_id];
$paramTypes = "i";

// Search
if (!empty($search)) {
    $whereClauses[] = "(customer_name LIKE ? OR email LIKE ? OR phone LIKE ? OR customer_code LIKE ? OR contact_person LIKE ?)";
    $searchTerm = "%{$search}%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $paramTypes .= "sssss";
}

// Filter
switch ($filter) {
    case 'active':
        $whereClauses[] = "status = 'Active'";
        break;
    case 'overdue':
        // Customers with overdue invoices (due date passed and unpaid)
        $whereClauses[] = "id IN (
            SELECT customer_id FROM invoices 
            WHERE payment_status = 'Unpaid' AND due_date < CURDATE() AND user_id = ?
        )";
        $params[] = $user_id;
        $paramTypes .= "i";
        break;
    case 'overlimit':
        $whereClauses[] = "balance > credit_limit AND credit_limit > 0";
        break;
    case 'inactive':
        $whereClauses[] = "status = 'Inactive'";
        break;
    case 'onhold':
        $whereClauses[] = "status = 'On Hold'";
        break;
}

// Customer Type filter
if (!empty($customerType)) {
    $whereClauses[] = "customer_type = ?";
    $params[] = $customerType;
    $paramTypes .= "s";
}

// Status filter
if (!empty($status)) {
    $whereClauses[] = "status = ?";
    $params[] = $status;
    $paramTypes .= "s";
}

// Build ORDER BY
$orderBy = "customer_name ASC";
switch ($sortBy) {
    case 'name_desc':
        $orderBy = "customer_name DESC";
        break;
    case 'balance_desc':
        $orderBy = "balance DESC";
        break;
    case 'balance_asc':
        $orderBy = "balance ASC";
        break;
    case 'recent':
        $orderBy = "created_at DESC";
        break;
    case 'oldest':
        $orderBy = "created_at ASC";
        break;
    case 'credit_limit_desc':
        $orderBy = "credit_limit DESC";
        break;
    case 'credit_limit_asc':
        $orderBy = "credit_limit ASC";
        break;
}

// Build WHERE SQL
$whereSQL = implode(' AND ', $whereClauses);

try {
    // Count total records
    $countQuery = "SELECT COUNT(*) as total FROM customers WHERE $whereSQL";
    $stmt = $conn->prepare($countQuery);

    if ($stmt === false) {
        throw new Exception("Prepare failed: " . $conn->error);
    }

    // Bind parameters for count
    if (!empty($params)) {
        $stmt->bind_param($paramTypes, ...$params);
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $totalRow = $result->fetch_assoc();
    $total = $totalRow['total'] ?? 0;
    $stmt->close();

    // Fetch customers
    $query = "SELECT 
                id,
                customer_name,
                customer_code,
                customer_type,
                contact_person,
                email,
                phone,
                address,
                balance,
                credit_limit,
                payment_terms,
                status,
                created_at,
                updated_at,
                tax_id,
                tax_rate,
                discount_rate,
                currency,
                notes,
                total_outstanding
              FROM customers
              WHERE $whereSQL
              ORDER BY $orderBy
              LIMIT ? OFFSET ?";

    // Add limit and offset to params
    $limitParams = $params;
    $limitParams[] = $pageSize;
    $limitParams[] = $offset;
    $limitParamTypes = $paramTypes . "ii";

    $stmt = $conn->prepare($query);

    if ($stmt === false) {
        throw new Exception("Prepare failed: " . $conn->error);
    }

    $stmt->bind_param($limitParamTypes, ...$limitParams);
    $stmt->execute();
    $result = $stmt->get_result();

    $customers = [];
    while ($row = $result->fetch_assoc()) {
        $customers[] = [
            'id' => $row['id'],
            'customer_name' => htmlspecialchars($row['customer_name'] ?? ''),
            'customer_code' => htmlspecialchars($row['customer_code'] ?? ''),
            'customer_type' => htmlspecialchars($row['customer_type'] ?? 'Individual'),
            'contact_person' => htmlspecialchars($row['contact_person'] ?? ''),
            'email' => htmlspecialchars($row['email'] ?? ''),
            'phone' => htmlspecialchars($row['phone'] ?? ''),
            'address' => htmlspecialchars($row['address'] ?? ''),
            'balance' => (float) ($row['balance'] ?? 0),
            'credit_limit' => (float) ($row['credit_limit'] ?? 0),
            'payment_terms' => htmlspecialchars($row['payment_terms'] ?? 'Net 30'),
            'status' => htmlspecialchars($row['status'] ?? 'Active'),
            'created_at' => $row['created_at'] ?? date('Y-m-d H:i:s'),
            'updated_at' => $row['updated_at'] ?? date('Y-m-d H:i:s'),
            'tax_id' => htmlspecialchars($row['tax_id'] ?? ''),
            'tax_rate' => (float) ($row['tax_rate'] ?? 0),
            'discount_rate' => (float) ($row['discount_rate'] ?? 0),
            'currency' => htmlspecialchars($row['currency'] ?? 'MWK'),
            'notes' => htmlspecialchars($row['notes'] ?? ''),
            'total_outstanding' => (float) ($row['total_outstanding'] ?? 0)
        ];
    }

    $stmt->close();
    $conn->close();

    header('Content-Type: application/json');
    echo json_encode([
        'success' => true,
        'customers' => $customers,
        'total' => $total,
        'page' => $page,
        'pageSize' => $pageSize,
        'totalPages' => ceil($total / $pageSize)
    ]);

} catch (Exception $e) {
    if (isset($stmt) && $stmt) {
        $stmt->close();
    }
    if (isset($conn) && $conn) {
        $conn->close();
    }

    error_log("Error in load_customers.php: " . $e->getMessage());

    header('Content-Type: application/json');
    echo json_encode([
        'success' => false,
        'message' => 'An error occurred while loading customers',
        'error' => $e->getMessage(),
        'debug' => [
            'query' => $query ?? '',
            'params' => $limitParams ?? [],
            'whereSQL' => $whereSQL ?? ''
        ]
    ]);
}
?>