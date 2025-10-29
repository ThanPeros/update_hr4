<?php
// benefits-tracking.php - Benefits Tracking Administration
ob_start();
session_start();
include '../includes/sidebar.php';
// Initialize theme if not set
if (!isset($_SESSION['theme'])) {
    $_SESSION['theme'] = 'light';
}

// Handle theme toggle
if (isset($_GET['toggle_theme'])) {
    $_SESSION['theme'] = ($_SESSION['theme'] === 'light') ? 'dark' : 'light';
    $current_url = strtok($_SERVER["REQUEST_URI"], '?');
    ob_end_clean();
    header('Location: ' . $current_url);
    exit;
}

$currentTheme = isset($_SESSION['theme']) ? $_SESSION['theme'] : 'light';

include '../config/db.php';

// First, let's check the structure of the employees table
$employee_columns = $conn->query("SHOW COLUMNS FROM employees");
$employee_fields = [];
while ($col = $employee_columns->fetch_assoc()) {
    $employee_fields[] = $col['Field'];
}

// Determine which name fields exist
$has_first_name = in_array('first_name', $employee_fields);
$has_last_name = in_array('last_name', $employee_fields);
$has_name = in_array('name', $employee_fields);
$has_employee_name = in_array('employee_name', $employee_fields);

// Build the employee name selection based on available columns
if ($has_first_name && $has_last_name) {
    $name_select = "CONCAT(first_name, ' ', last_name) as employee_name";
} elseif ($has_name) {
    $name_select = "name as employee_name";
} elseif ($has_employee_name) {
    $name_select = "employee_name";
} else {
    // If no name columns exist, use ID as fallback
    $name_select = "CONCAT('Employee ', id) as employee_name";
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_health_allowance'])) {
        addHealthAllowance($conn, $_POST);
    } elseif (isset($_POST['add_reimbursement'])) {
        addReimbursement($conn, $_POST);
    } elseif (isset($_POST['add_wellness_program'])) {
        addWellnessProgram($conn, $_POST);
    } elseif (isset($_POST['update_allowance_status'])) {
        updateAllowanceStatus($conn, $_POST);
    } elseif (isset($_POST['update_reimbursement_status'])) {
        updateReimbursementStatus($conn, $_POST);
    } elseif (isset($_POST['update_wellness_status'])) {
        updateWellnessStatus($conn, $_POST);
    }
}

// Function to add health allowance
function addHealthAllowance($conn, $data)
{
    // Check if health allowances table exists, create if not
    $table_exists = $conn->query("SHOW TABLES LIKE 'health_allowances'")->num_rows > 0;

    if (!$table_exists) {
        $create_table_sql = "
            CREATE TABLE health_allowances (
                id INT AUTO_INCREMENT PRIMARY KEY,
                employee_id INT,
                employee_name VARCHAR(255),
                department VARCHAR(100),
                allowance_type ENUM('Medical', 'Dental', 'Vision', 'Wellness', 'Other') DEFAULT 'Medical',
                allowance_amount DECIMAL(10,2),
                utilization_amount DECIMAL(10,2) DEFAULT 0,
                remaining_balance DECIMAL(10,2),
                fiscal_year YEAR,
                status ENUM('Active', 'Utilized', 'Expired', 'Cancelled') DEFAULT 'Active',
                notes TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            )
        ";
        if (!$conn->query($create_table_sql)) {
            $_SESSION['error_message'] = "Error creating health allowances table: " . $conn->error;
            return;
        }
    }

    $remaining_balance = $data['allowance_amount'] - $data['utilization_amount'];

    $sql = "INSERT INTO health_allowances (employee_id, employee_name, department, allowance_type, allowance_amount, utilization_amount, remaining_balance, fiscal_year, status, notes) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $_SESSION['error_message'] = "Error preparing statement: " . $conn->error;
        return;
    }

    $stmt->bind_param(
        "issssddsss",
        $data['employee_id'],
        $data['employee_name'],
        $data['department'],
        $data['allowance_type'],
        $data['allowance_amount'],
        $data['utilization_amount'],
        $remaining_balance,
        $data['fiscal_year'],
        $data['status'],
        $data['notes']
    );

    if ($stmt->execute()) {
        $_SESSION['success_message'] = "Health allowance added successfully!";
    } else {
        $_SESSION['error_message'] = "Error adding health allowance: " . $stmt->error;
    }
    $stmt->close();
}

// Function to add reimbursement
function addReimbursement($conn, $data)
{
    // Check if reimbursements table exists, create if not
    $table_exists = $conn->query("SHOW TABLES LIKE 'reimbursements'")->num_rows > 0;

    if (!$table_exists) {
        $create_table_sql = "
            CREATE TABLE reimbursements (
                id INT AUTO_INCREMENT PRIMARY KEY,
                employee_id INT,
                employee_name VARCHAR(255),
                department VARCHAR(100),
                reimbursement_type ENUM('Medical', 'Dental', 'Vision', 'Prescription', 'Wellness', 'Other') DEFAULT 'Medical',
                expense_date DATE,
                amount DECIMAL(10,2),
                description TEXT,
                receipt_number VARCHAR(100),
                status ENUM('Pending', 'Approved', 'Rejected', 'Paid') DEFAULT 'Pending',
                approved_amount DECIMAL(10,2),
                approved_by VARCHAR(255),
                approval_date DATE,
                payment_date DATE,
                notes TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ";
        if (!$conn->query($create_table_sql)) {
            $_SESSION['error_message'] = "Error creating reimbursements table: " . $conn->error;
            return;
        }
    }

    $sql = "INSERT INTO reimbursements (employee_id, employee_name, department, reimbursement_type, expense_date, amount, description, receipt_number, status, notes) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $_SESSION['error_message'] = "Error preparing statement: " . $conn->error;
        return;
    }

    $stmt->bind_param(
        "issssdssss",
        $data['employee_id'],
        $data['employee_name'],
        $data['department'],
        $data['reimbursement_type'],
        $data['expense_date'],
        $data['amount'],
        $data['description'],
        $data['receipt_number'],
        $data['status'],
        $data['notes']
    );

    if ($stmt->execute()) {
        $_SESSION['success_message'] = "Reimbursement request added successfully!";
    } else {
        $_SESSION['error_message'] = "Error adding reimbursement: " . $stmt->error;
    }
    $stmt->close();
}

// Function to add wellness program
function addWellnessProgram($conn, $data)
{
    // Check if wellness programs table exists, create if not
    $table_exists = $conn->query("SHOW TABLES LIKE 'wellness_programs'")->num_rows > 0;

    if (!$table_exists) {
        $create_table_sql = "
            CREATE TABLE wellness_programs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                employee_id INT,
                employee_name VARCHAR(255),
                department VARCHAR(100),
                program_type ENUM('Fitness', 'Mental Health', 'Nutrition', 'Preventive Care', 'Health Screening', 'Other') DEFAULT 'Fitness',
                program_name VARCHAR(255),
                provider VARCHAR(255),
                start_date DATE,
                end_date DATE,
                cost DECIMAL(10,2),
                company_subsidy DECIMAL(10,2),
                employee_cost DECIMAL(10,2),
                status ENUM('Enrolled', 'Completed', 'Cancelled', 'Pending') DEFAULT 'Enrolled',
                completion_date DATE,
                notes TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ";
        if (!$conn->query($create_table_sql)) {
            $_SESSION['error_message'] = "Error creating wellness programs table: " . $conn->error;
            return;
        }
    }

    $employee_cost = $data['cost'] - $data['company_subsidy'];

    $sql = "INSERT INTO wellness_programs (employee_id, employee_name, department, program_type, program_name, provider, start_date, end_date, cost, company_subsidy, employee_cost, status, notes) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $_SESSION['error_message'] = "Error preparing statement: " . $conn->error;
        return;
    }

    $stmt->bind_param(
        "issssssddddss",
        $data['employee_id'],
        $data['employee_name'],
        $data['department'],
        $data['program_type'],
        $data['program_name'],
        $data['provider'],
        $data['start_date'],
        $data['end_date'],
        $data['cost'],
        $data['company_subsidy'],
        $employee_cost,
        $data['status'],
        $data['notes']
    );

    if ($stmt->execute()) {
        $_SESSION['success_message'] = "Wellness program enrollment added successfully!";
    } else {
        $_SESSION['error_message'] = "Error adding wellness program: " . $stmt->error;
    }
    $stmt->close();
}

// Function to update allowance status
function updateAllowanceStatus($conn, $data)
{
    $sql = "UPDATE health_allowances SET status = ?, notes = CONCAT(IFNULL(notes, ''), ?) WHERE id = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $_SESSION['error_message'] = "Error preparing statement: " . $conn->error;
        return;
    }

    $note = "\nStatus updated to " . $data['status'] . " on " . date('Y-m-d');
    $stmt->bind_param("ssi", $data['status'], $note, $data['allowance_id']);

    if ($stmt->execute()) {
        $_SESSION['success_message'] = "Allowance status updated successfully!";
    } else {
        $_SESSION['error_message'] = "Error updating allowance status: " . $stmt->error;
    }
    $stmt->close();
}

// Function to update reimbursement status
function updateReimbursementStatus($conn, $data)
{
    $sql = "UPDATE reimbursements SET status = ?, approved_amount = ?, approved_by = ?, approval_date = ?, payment_date = ?, notes = CONCAT(IFNULL(notes, ''), ?) WHERE id = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $_SESSION['error_message'] = "Error preparing statement: " . $conn->error;
        return;
    }

    $note = "\nStatus updated to " . $data['status'] . " on " . date('Y-m-d');
    $payment_date = ($data['status'] == 'Paid') ? date('Y-m-d') : null;

    $stmt->bind_param(
        "sdssssi",
        $data['status'],
        $data['approved_amount'],
        $data['approved_by'],
        date('Y-m-d'),
        $payment_date,
        $note,
        $data['reimbursement_id']
    );

    if ($stmt->execute()) {
        $_SESSION['success_message'] = "Reimbursement status updated successfully!";
    } else {
        $_SESSION['error_message'] = "Error updating reimbursement status: " . $stmt->error;
    }
    $stmt->close();
}

// Function to update wellness program status
function updateWellnessStatus($conn, $data)
{
    $sql = "UPDATE wellness_programs SET status = ?, completion_date = ?, notes = CONCAT(IFNULL(notes, ''), ?) WHERE id = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $_SESSION['error_message'] = "Error preparing statement: " . $conn->error;
        return;
    }

    $note = "\nStatus updated to " . $data['status'] . " on " . date('Y-m-d');
    $completion_date = ($data['status'] == 'Completed') ? date('Y-m-d') : null;

    $stmt->bind_param("sssi", $data['status'], $completion_date, $note, $data['wellness_id']);

    if ($stmt->execute()) {
        $_SESSION['success_message'] = "Wellness program status updated successfully!";
    } else {
        $_SESSION['error_message'] = "Error updating wellness program status: " . $stmt->error;
    }
    $stmt->close();
}

// Get employees for dropdown
$employees_query = "SELECT id, department, $name_select FROM employees ORDER BY employee_name";
$employees = $conn->query($employees_query);

if (!$employees) {
    // Fallback if the query fails
    $employees = $conn->query("SELECT id, 'General' as department, CONCAT('Employee ', id) as employee_name FROM employees ORDER BY id");
}

// Check if tables exist and get data
$health_allowances_exists = $conn->query("SHOW TABLES LIKE 'health_allowances'")->num_rows > 0;
$reimbursements_exists = $conn->query("SHOW TABLES LIKE 'reimbursements'")->num_rows > 0;
$wellness_programs_exists = $conn->query("SHOW TABLES LIKE 'wellness_programs'")->num_rows > 0;

if ($health_allowances_exists) {
    $health_allowances = $conn->query("SELECT * FROM health_allowances ORDER BY status, fiscal_year DESC");
} else {
    $health_allowances = false;
}

if ($reimbursements_exists) {
    $reimbursements = $conn->query("SELECT * FROM reimbursements ORDER BY status, expense_date DESC");
} else {
    $reimbursements = false;
}

if ($wellness_programs_exists) {
    $wellness_programs = $conn->query("SELECT * FROM wellness_programs ORDER BY status, start_date DESC");
} else {
    $wellness_programs = false;
}

// Get statistics
$total_employees = $conn->query("SELECT COUNT(*) as count FROM employees")->fetch_assoc()['count'];

// Health Allowances Statistics
if ($health_allowances_exists) {
    $allowance_stats = $conn->query("
        SELECT 
            COUNT(*) as total_allowances,
            COUNT(DISTINCT employee_id) as employees_with_allowances,
            SUM(allowance_amount) as total_allowance_budget,
            SUM(utilization_amount) as total_utilized,
            SUM(remaining_balance) as total_remaining,
            AVG(allowance_amount) as avg_allowance
        FROM health_allowances
        WHERE status = 'Active'
    ")->fetch_assoc();
} else {
    $allowance_stats = [
        'total_allowances' => 0,
        'employees_with_allowances' => 0,
        'total_allowance_budget' => 0,
        'total_utilized' => 0,
        'total_remaining' => 0,
        'avg_allowance' => 0
    ];
}

// Reimbursements Statistics
if ($reimbursements_exists) {
    $reimbursement_stats = $conn->query("
        SELECT 
            COUNT(*) as total_requests,
            COUNT(CASE WHEN status = 'Pending' THEN 1 END) as pending_requests,
            COUNT(CASE WHEN status = 'Approved' THEN 1 END) as approved_requests,
            COUNT(CASE WHEN status = 'Paid' THEN 1 END) as paid_requests,
            SUM(amount) as total_requested,
            SUM(approved_amount) as total_approved,
            AVG(amount) as avg_request
        FROM reimbursements
    ")->fetch_assoc();
} else {
    $reimbursement_stats = [
        'total_requests' => 0,
        'pending_requests' => 0,
        'approved_requests' => 0,
        'paid_requests' => 0,
        'total_requested' => 0,
        'total_approved' => 0,
        'avg_request' => 0
    ];
}

// Wellness Programs Statistics
if ($wellness_programs_exists) {
    $wellness_stats = $conn->query("
        SELECT 
            COUNT(*) as total_enrollments,
            COUNT(DISTINCT employee_id) as employees_in_wellness,
            COUNT(CASE WHEN status = 'Completed' THEN 1 END) as completed_programs,
            SUM(cost) as total_program_cost,
            SUM(company_subsidy) as total_company_subsidy,
            AVG(cost) as avg_program_cost
        FROM wellness_programs
    ")->fetch_assoc();
} else {
    $wellness_stats = [
        'total_enrollments' => 0,
        'employees_in_wellness' => 0,
        'completed_programs' => 0,
        'total_program_cost' => 0,
        'total_company_subsidy' => 0,
        'avg_program_cost' => 0
    ];
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Benefits Tracking | HR System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Using the same CSS styles as previous pages */
        :root {
            --primary-color: #4e73df;
            --secondary-color: #f8f9fc;
            --dark-bg: #2c3e50;
            --dark-card: #34495e;
            --text-light: #f8f9fa;
            --text-dark: #212529;
            --border-radius: 0.35rem;
            --shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15);
            --warning-color: #f6c23e;
            --danger-color: #e74a3b;
            --success-color: #1cc88a;
            --info-color: #36b9cc;
            --purple-color: #6f42c1;
            --teal-color: #20c9a6;
            --orange-color: #fd7e14;
            --pink-color: #e83e8c;
            --indigo-color: #6610f2;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Segoe UI', system-ui, sans-serif;
            background-color: var(--secondary-color);
            color: var(--text-dark);
            transition: background 0.3s, color 0.3s;
            line-height: 1.4;
            overflow-x: hidden;
        }

        body.dark-mode {
            background-color: var(--dark-bg);
            color: var(--text-light);
        }

        .theme-toggle-container {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1000;
        }

        .theme-toggle-btn {
            background: #f8f9fc;
            border: 1px solid #e3e6f0;
            border-radius: 20px;
            padding: 10px 15px;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.9rem;
            transition: all 0.3s;
            text-decoration: none;
            color: inherit;
            box-shadow: var(--shadow);
        }

        body.dark-mode .theme-toggle-btn {
            background: #2d3748;
            border-color: #4a5568;
            color: white;
        }

        .theme-toggle-btn:hover {
            background: #e9ecef;
            transform: translateY(-1px);
        }

        body.dark-mode .theme-toggle-btn:hover {
            background: #4a5568;
        }

        .main-content {
            padding: 2rem;
            min-height: 100vh;
            background-color: var(--secondary-color);
            width: 100%;
        }

        body.dark-mode .main-content {
            background-color: var(--dark-bg);
        }

        .content-area {
            width: 100%;
            min-height: 100%;
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            overflow: hidden;
        }

        body.dark-mode .content-area {
            background: var(--dark-card);
        }

        .page-header {
            padding: 1.5rem;
            border-bottom: 1px solid #e3e6f0;
            background: #f8f9fc;
        }

        body.dark-mode .page-header {
            background: #2d3748;
            border-bottom: 1px solid #4a5568;
        }

        .page-title {
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .page-subtitle {
            color: #6c757d;
            font-size: 0.9rem;
        }

        body.dark-mode .page-subtitle {
            color: #a0aec0;
        }

        .nav-container {
            padding: 1rem 1.5rem;
            border-bottom: 1px solid #e3e6f0;
            background: #f8f9fc;
        }

        body.dark-mode .nav-container {
            background: #2d3748;
            border-bottom: 1px solid #4a5568;
        }

        .nav-breadcrumb {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.9rem;
        }

        .nav-link {
            color: var(--primary-color);
            text-decoration: none;
            transition: color 0.3s;
        }

        .nav-link:hover {
            color: #2e59d9;
        }

        /* Stats Cards */
        .stats-container {
            padding: 1.5rem;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
        }

        .stat-card {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            padding: 1.5rem;
            border-left: 4px solid var(--primary-color);
            transition: all 0.3s;
        }

        body.dark-mode .stat-card {
            background: var(--dark-card);
        }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 0.5rem 2rem 0 rgba(58, 59, 69, 0.2);
        }

        .stat-card.warning {
            border-left-color: var(--warning-color);
        }

        .stat-card.success {
            border-left-color: var(--success-color);
        }

        .stat-card.info {
            border-left-color: var(--info-color);
        }

        .stat-card.purple {
            border-left-color: var(--purple-color);
        }

        .stat-card.teal {
            border-left-color: var(--teal-color);
        }

        .stat-card.orange {
            border-left-color: var(--orange-color);
        }

        .stat-card.danger {
            border-left-color: var(--danger-color);
        }

        .stat-card.pink {
            border-left-color: var(--pink-color);
        }

        .stat-card.indigo {
            border-left-color: var(--indigo-color);
        }

        .stat-value {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }

        .stat-label {
            color: #6c757d;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        body.dark-mode .stat-label {
            color: #a0aec0;
        }

        /* Tabs */
        .tabs-container {
            padding: 0 1.5rem;
        }

        .tabs {
            display: flex;
            border-bottom: 1px solid #e3e6f0;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
        }

        body.dark-mode .tabs {
            border-bottom-color: #4a5568;
        }

        .tab {
            padding: 1rem 1.5rem;
            background: none;
            border: none;
            cursor: pointer;
            font-weight: 600;
            color: #6c757d;
            border-bottom: 3px solid transparent;
            transition: all 0.3s;
            white-space: nowrap;
        }

        body.dark-mode .tab {
            color: #a0aec0;
        }

        .tab.active {
            color: var(--primary-color);
            border-bottom-color: var(--primary-color);
        }

        .tab:hover {
            color: var(--primary-color);
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        /* Forms */
        .form-container {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }

        body.dark-mode .form-container {
            background: var(--dark-card);
        }

        .form-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid #e3e6f0;
        }

        body.dark-mode .form-header {
            border-bottom-color: #4a5568;
        }

        .form-title {
            font-size: 1.2rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .form-group {
            margin-bottom: 1rem;
        }

        .form-label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            font-size: 0.9rem;
        }

        .form-input,
        .form-select,
        .form-textarea {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #e3e6f0;
            border-radius: var(--border-radius);
            font-size: 1rem;
            transition: all 0.3s;
        }

        body.dark-mode .form-input,
        body.dark-mode .form-select,
        body.dark-mode .form-textarea {
            background: #2d3748;
            border-color: #4a5568;
            color: white;
        }

        .form-input:focus,
        .form-select:focus,
        .form-textarea:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(78, 115, 223, 0.1);
        }

        .form-textarea {
            resize: vertical;
            min-height: 80px;
        }

        .form-actions {
            display: flex;
            gap: 0.5rem;
            justify-content: flex-end;
        }

        /* Tables */
        .table-container {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            overflow: hidden;
            margin-bottom: 1.5rem;
        }

        body.dark-mode .table-container {
            background: var(--dark-card);
        }

        .table-header {
            padding: 1.5rem;
            border-bottom: 1px solid #e3e6f0;
            background: #f8f9fc;
        }

        body.dark-mode .table-header {
            background: #2d3748;
            border-bottom-color: #4a5568;
        }

        .table-title {
            font-size: 1.2rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th,
        td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid #e3e6f0;
        }

        body.dark-mode th,
        body.dark-mode td {
            border-bottom-color: #4a5568;
        }

        th {
            background: #f8f9fc;
            font-weight: 600;
            font-size: 0.9rem;
        }

        body.dark-mode th {
            background: #2d3748;
        }

        tr:hover {
            background: #f8f9fc;
        }

        body.dark-mode tr:hover {
            background: #2d3748;
        }

        .status-badge {
            padding: 0.25rem 0.5rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .status-active,
        .status-enrolled,
        .status-approved,
        .status-paid {
            background: #d1f2eb;
            color: #1cc88a;
        }

        .status-pending {
            background: #fef5e7;
            color: #f6c23e;
        }

        .status-cancelled,
        .status-rejected,
        .status-expired {
            background: #fde8e8;
            color: #e74a3b;
        }

        .status-utilized {
            background: #e8f4fd;
            color: #36b9cc;
        }

        .status-completed {
            background: #e8f6f3;
            color: #20c9a6;
        }

        .action-buttons {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        /* Buttons */
        .btn {
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: var(--border-radius);
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            text-decoration: none;
            font-size: 0.9rem;
        }

        .btn-primary {
            background: var(--primary-color);
            color: white;
        }

        .btn-primary:hover {
            background: #2e59d9;
            transform: translateY(-1px);
        }

        .btn-success {
            background: var(--success-color);
            color: white;
        }

        .btn-success:hover {
            background: #17a673;
            transform: translateY(-1px);
        }

        .btn-danger {
            background: var(--danger-color);
            color: white;
        }

        .btn-danger:hover {
            background: #dc3545;
            transform: translateY(-1px);
        }

        .btn-warning {
            background: var(--warning-color);
            color: #212529;
        }

        .btn-warning:hover {
            background: #e0a800;
            transform: translateY(-1px);
        }

        .btn-secondary {
            background: #6c757d;
            color: white;
        }

        .btn-secondary:hover {
            background: #5a6268;
            transform: translateY(-1px);
        }

        .btn-info {
            background: var(--info-color);
            color: white;
        }

        .btn-info:hover {
            background: #2c9faf;
            transform: translateY(-1px);
        }

        .btn-teal {
            background: var(--teal-color);
            color: white;
        }

        .btn-teal:hover {
            background: #1aa18a;
            transform: translateY(-1px);
        }

        .btn-orange {
            background: var(--orange-color);
            color: white;
        }

        .btn-orange:hover {
            background: #e56a00;
            transform: translateY(-1px);
        }

        .btn-sm {
            padding: 0.5rem 1rem;
            font-size: 0.9rem;
        }

        /* Alerts */
        .alert {
            padding: 1rem;
            border-radius: var(--border-radius);
            margin: 1rem 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .alert-success {
            background: #d1f2eb;
            color: #1cc88a;
            border: 1px solid #1cc88a;
        }

        .alert-error {
            background: #fde8e8;
            color: #e74a3b;
            border: 1px solid #e74a3b;
        }

        .empty-state {
            text-align: center;
            padding: 3rem;
            color: #6c757d;
        }

        body.dark-mode .empty-state {
            color: #a0aec0;
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            color: #dee2e6;
        }

        body.dark-mode .empty-state i {
            color: #4a5568;
        }

        /* Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }

        .modal-content {
            background: white;
            border-radius: var(--border-radius);
            padding: 2rem;
            width: 90%;
            max-width: 500px;
            max-height: 90vh;
            overflow-y: auto;
        }

        body.dark-mode .modal-content {
            background: var(--dark-card);
        }

        .modal-header {
            display: flex;
            justify-content: between;
            align-items: center;
            margin-bottom: 1.5rem;
        }

        .modal-title {
            font-size: 1.3rem;
            font-weight: 600;
        }

        .modal-close {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: #6c757d;
        }

        body.dark-mode .modal-close {
            color: #a0aec0;
        }

        @media(max-width:768px) {
            .main-content {
                padding: 1rem;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .form-actions {
                flex-direction: column;
            }

            .tabs {
                flex-direction: column;
            }

            .table-container {
                overflow-x: auto;
            }

            table {
                min-width: 1000px;
            }

            .action-buttons {
                flex-direction: column;
            }
        }

        @media(max-width:480px) {
            .main-content {
                padding: 0.8rem;
            }

            .stats-container {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body class="<?php echo $currentTheme === 'dark' ? 'dark-mode' : ''; ?>">

    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="content-area">
            <!-- Page Header -->
            <div class="page-header">
                <h1 class="page-title">
                    <i class="fas fa-clipboard-list"></i>
                    Benefits Tracking
                </h1>
                <p class="page-subtitle">Manage health allowances, reimbursements, and wellness programs</p>
            </div>

            <!-- Navigation -->
            <div class="nav-container">
                <nav class="nav-breadcrumb">
                    <a href="../hr-dashboard/index.php" class="nav-link">
                        <i class="fas fa-home"></i>
                        Dashboard
                    </a>
                    <i class="fas fa-chevron-right"></i>
                    <span>Benefits Tracking</span>
                </nav>
            </div>

            <!-- Alerts -->
            <?php if (isset($_SESSION['success_message'])): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i>
                    <?php echo $_SESSION['success_message'];
                    unset($_SESSION['success_message']); ?>
                </div>
            <?php endif; ?>

            <?php if (isset($_SESSION['error_message'])): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i>
                    <?php echo $_SESSION['error_message'];
                    unset($_SESSION['error_message']); ?>
                </div>
            <?php endif; ?>

            <!-- Statistics Cards -->
            <div class="stats-container">
                <div class="stat-card">
                    <div class="stat-value"><?php echo $total_employees; ?></div>
                    <div class="stat-label">Total Employees</div>
                    <i class="fas fa-users" style="float: right; color: #4e73df; font-size: 1.5rem;"></i>
                </div>
                <div class="stat-card success">
                    <div class="stat-value"><?php echo $allowance_stats['employees_with_allowances']; ?></div>
                    <div class="stat-label">With Allowances</div>
                    <i class="fas fa-money-bill-wave" style="float: right; color: #1cc88a; font-size: 1.5rem;"></i>
                </div>
                <div class="stat-card info">
                    <div class="stat-value"><?php echo $wellness_stats['employees_in_wellness']; ?></div>
                    <div class="stat-label">In Wellness Programs</div>
                    <i class="fas fa-heartbeat" style="float: right; color: #36b9cc; font-size: 1.5rem;"></i>
                </div>
                <div class="stat-card purple">
                    <div class="stat-value"><?php echo $reimbursement_stats['total_requests']; ?></div>
                    <div class="stat-label">Reimbursement Requests</div>
                    <i class="fas fa-receipt" style="float: right; color: #6f42c1; font-size: 1.5rem;"></i>
                </div>
            </div>

            <!-- Financial Overview -->
            <div class="stats-container">
                <div class="stat-card teal">
                    <div class="stat-value">₱<?php echo number_format($allowance_stats['total_allowance_budget'], 2); ?></div>
                    <div class="stat-label">Total Allowance Budget</div>
                    <i class="fas fa-piggy-bank" style="float: right; color: #20c9a6; font-size: 1.5rem;"></i>
                </div>
                <div class="stat-card orange">
                    <div class="stat-value">₱<?php echo number_format($reimbursement_stats['total_approved'], 2); ?></div>
                    <div class="stat-label">Approved Reimbursements</div>
                    <i class="fas fa-hand-holding-usd" style="float: right; color: #fd7e14; font-size: 1.5rem;"></i>
                </div>
                <div class="stat-card pink">
                    <div class="stat-value">₱<?php echo number_format($wellness_stats['total_company_subsidy'], 2); ?></div>
                    <div class="stat-label">Wellness Subsidies</div>
                    <i class="fas fa-dumbbell" style="float: right; color: #e83e8c; font-size: 1.5rem;"></i>
                </div>
                <div class="stat-card indigo">
                    <div class="stat-value">₱<?php echo number_format($allowance_stats['total_remaining'], 2); ?></div>
                    <div class="stat-label">Remaining Allowances</div>
                    <i class="fas fa-wallet" style="float: right; color: #6610f2; font-size: 1.5rem;"></i>
                </div>
            </div>

            <!-- Tabs -->
            <div class="tabs-container">
                <div class="tabs">
                    <button class="tab active" onclick="openTab('health-allowances-tab')">
                        <i class="fas fa-money-bill-wave"></i>
                        Health Allowances
                    </button>
                    <button class="tab" onclick="openTab('reimbursements-tab')">
                        <i class="fas fa-receipt"></i>
                        Reimbursements
                    </button>
                    <button class="tab" onclick="openTab('wellness-tab')">
                        <i class="fas fa-heartbeat"></i>
                        Wellness Programs
                    </button>
                </div>

                <!-- Health Allowances Tab -->
                <div id="health-allowances-tab" class="tab-content active">
                    <!-- Add Health Allowance Form -->
                    <div class="form-container">
                        <div class="form-header">
                            <h2 class="form-title">
                                <i class="fas fa-plus-circle"></i>
                                Add Health Allowance
                            </h2>
                        </div>
                        <form method="POST" action="">
                            <div class="form-grid">
                                <div class="form-group">
                                    <label class="form-label">Employee</label>
                                    <select name="employee_id" class="form-select" required onchange="fillEmployeeInfo(this, 'health')">
                                        <option value="">Select Employee</option>
                                        <?php while ($employee = $employees->fetch_assoc()): ?>
                                            <option value="<?php echo $employee['id']; ?>" data-name="<?php echo htmlspecialchars($employee['employee_name']); ?>" data-dept="<?php echo htmlspecialchars($employee['department']); ?>">
                                                <?php echo htmlspecialchars($employee['employee_name'] . ' - ' . $employee['department']); ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Employee Name</label>
                                    <input type="text" name="employee_name" class="form-input" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Department</label>
                                    <input type="text" name="department" class="form-input" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Allowance Type</label>
                                    <select name="allowance_type" class="form-select" required>
                                        <option value="Medical">Medical</option>
                                        <option value="Dental">Dental</option>
                                        <option value="Vision">Vision</option>
                                        <option value="Wellness">Wellness</option>
                                        <option value="Other">Other</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Allowance Amount (₱)</label>
                                    <input type="number" name="allowance_amount" class="form-input" step="0.01" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Utilization Amount (₱)</label>
                                    <input type="number" name="utilization_amount" class="form-input" step="0.01" value="0">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Fiscal Year</label>
                                    <select name="fiscal_year" class="form-select" required>
                                        <?php for ($year = date('Y'); $year >= 2020; $year--): ?>
                                            <option value="<?php echo $year; ?>" <?php echo $year == date('Y') ? 'selected' : ''; ?>>
                                                <?php echo $year; ?>
                                            </option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Status</label>
                                    <select name="status" class="form-select" required>
                                        <option value="Active">Active</option>
                                        <option value="Utilized">Utilized</option>
                                        <option value="Expired">Expired</option>
                                        <option value="Cancelled">Cancelled</option>
                                    </select>
                                </div>
                                <div class="form-group" style="grid-column: 1 / -1;">
                                    <label class="form-label">Notes</label>
                                    <textarea name="notes" class="form-textarea" placeholder="Additional notes..."></textarea>
                                </div>
                            </div>
                            <div class="form-actions">
                                <button type="submit" name="add_health_allowance" class="btn btn-primary">
                                    <i class="fas fa-save"></i>
                                    Add Allowance
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- Health Allowances Table -->
                    <div class="table-container">
                        <div class="table-header">
                            <h2 class="table-title">
                                <i class="fas fa-list"></i>
                                Health Allowances
                            </h2>
                        </div>
                        <?php if ($health_allowances_exists && $health_allowances && $health_allowances->num_rows > 0): ?>
                            <table>
                                <thead>
                                    <tr>
                                        <th>Employee</th>
                                        <th>Department</th>
                                        <th>Type</th>
                                        <th>Allowance</th>
                                        <th>Utilized</th>
                                        <th>Balance</th>
                                        <th>Year</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($allowance = $health_allowances->fetch_assoc()): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($allowance['employee_name']); ?></td>
                                            <td><?php echo htmlspecialchars($allowance['department']); ?></td>
                                            <td><?php echo htmlspecialchars($allowance['allowance_type']); ?></td>
                                            <td>₱<?php echo number_format($allowance['allowance_amount'], 2); ?></td>
                                            <td>₱<?php echo number_format($allowance['utilization_amount'], 2); ?></td>
                                            <td>₱<?php echo number_format($allowance['remaining_balance'], 2); ?></td>
                                            <td><?php echo $allowance['fiscal_year']; ?></td>
                                            <td>
                                                <span class="status-badge status-<?php echo strtolower($allowance['status']); ?>">
                                                    <?php echo $allowance['status']; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="action-buttons">
                                                    <button class="btn btn-info btn-sm" onclick="updateAllowanceStatus(<?php echo $allowance['id']; ?>, '<?php echo $allowance['status']; ?>')">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-money-bill-wave"></i>
                                <h3>No Health Allowances Yet</h3>
                                <p>Add your first health allowance using the form above.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Reimbursements Tab -->
                <div id="reimbursements-tab" class="tab-content">
                    <!-- Add Reimbursement Form -->
                    <div class="form-container">
                        <div class="form-header">
                            <h2 class="form-title">
                                <i class="fas fa-plus-circle"></i>
                                Add Reimbursement Request
                            </h2>
                        </div>
                        <form method="POST" action="">
                            <div class="form-grid">
                                <div class="form-group">
                                    <label class="form-label">Employee</label>
                                    <select name="employee_id" class="form-select" required onchange="fillEmployeeInfo(this, 'reimbursement')">
                                        <option value="">Select Employee</option>
                                        <?php
                                        $employees->data_seek(0);
                                        while ($employee = $employees->fetch_assoc()): ?>
                                            <option value="<?php echo $employee['id']; ?>" data-name="<?php echo htmlspecialchars($employee['employee_name']); ?>" data-dept="<?php echo htmlspecialchars($employee['department']); ?>">
                                                <?php echo htmlspecialchars($employee['employee_name'] . ' - ' . $employee['department']); ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Employee Name</label>
                                    <input type="text" name="employee_name" class="form-input" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Department</label>
                                    <input type="text" name="department" class="form-input" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Reimbursement Type</label>
                                    <select name="reimbursement_type" class="form-select" required>
                                        <option value="Medical">Medical</option>
                                        <option value="Dental">Dental</option>
                                        <option value="Vision">Vision</option>
                                        <option value="Prescription">Prescription</option>
                                        <option value="Wellness">Wellness</option>
                                        <option value="Other">Other</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Expense Date</label>
                                    <input type="date" name="expense_date" class="form-input" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Amount (₱)</label>
                                    <input type="number" name="amount" class="form-input" step="0.01" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Receipt Number</label>
                                    <input type="text" name="receipt_number" class="form-input" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Status</label>
                                    <select name="status" class="form-select" required>
                                        <option value="Pending">Pending</option>
                                        <option value="Approved">Approved</option>
                                        <option value="Rejected">Rejected</option>
                                        <option value="Paid">Paid</option>
                                    </select>
                                </div>
                                <div class="form-group" style="grid-column: 1 / -1;">
                                    <label class="form-label">Description</label>
                                    <textarea name="description" class="form-textarea" placeholder="Describe the expense..." required></textarea>
                                </div>
                                <div class="form-group" style="grid-column: 1 / -1;">
                                    <label class="form-label">Notes</label>
                                    <textarea name="notes" class="form-textarea" placeholder="Additional notes..."></textarea>
                                </div>
                            </div>
                            <div class="form-actions">
                                <button type="submit" name="add_reimbursement" class="btn btn-primary">
                                    <i class="fas fa-save"></i>
                                    Add Reimbursement
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- Reimbursements Table -->
                    <div class="table-container">
                        <div class="table-header">
                            <h2 class="table-title">
                                <i class="fas fa-list"></i>
                                Reimbursement Requests
                            </h2>
                        </div>
                        <?php if ($reimbursements_exists && $reimbursements && $reimbursements->num_rows > 0): ?>
                            <table>
                                <thead>
                                    <tr>
                                        <th>Employee</th>
                                        <th>Department</th>
                                        <th>Type</th>
                                        <th>Expense Date</th>
                                        <th>Amount</th>
                                        <th>Approved</th>
                                        <th>Status</th>
                                        <th>Receipt #</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($reimbursement = $reimbursements->fetch_assoc()): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($reimbursement['employee_name']); ?></td>
                                            <td><?php echo htmlspecialchars($reimbursement['department']); ?></td>
                                            <td><?php echo htmlspecialchars($reimbursement['reimbursement_type']); ?></td>
                                            <td><?php echo $reimbursement['expense_date']; ?></td>
                                            <td>₱<?php echo number_format($reimbursement['amount'], 2); ?></td>
                                            <td>₱<?php echo number_format($reimbursement['approved_amount'], 2); ?></td>
                                            <td>
                                                <span class="status-badge status-<?php echo strtolower($reimbursement['status']); ?>">
                                                    <?php echo $reimbursement['status']; ?>
                                                </span>
                                            </td>
                                            <td><?php echo htmlspecialchars($reimbursement['receipt_number']); ?></td>
                                            <td>
                                                <div class="action-buttons">
                                                    <button class="btn btn-info btn-sm" onclick="updateReimbursementStatus(<?php echo $reimbursement['id']; ?>, '<?php echo $reimbursement['status']; ?>', <?php echo $reimbursement['amount']; ?>)">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-receipt"></i>
                                <h3>No Reimbursement Requests Yet</h3>
                                <p>Add your first reimbursement request using the form above.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Wellness Programs Tab -->
                <div id="wellness-tab" class="tab-content">
                    <!-- Add Wellness Program Form -->
                    <div class="form-container">
                        <div class="form-header">
                            <h2 class="form-title">
                                <i class="fas fa-plus-circle"></i>
                                Add Wellness Program Enrollment
                            </h2>
                        </div>
                        <form method="POST" action="">
                            <div class="form-grid">
                                <div class="form-group">
                                    <label class="form-label">Employee</label>
                                    <select name="employee_id" class="form-select" required onchange="fillEmployeeInfo(this, 'wellness')">
                                        <option value="">Select Employee</option>
                                        <?php
                                        $employees->data_seek(0);
                                        while ($employee = $employees->fetch_assoc()): ?>
                                            <option value="<?php echo $employee['id']; ?>" data-name="<?php echo htmlspecialchars($employee['employee_name']); ?>" data-dept="<?php echo htmlspecialchars($employee['department']); ?>">
                                                <?php echo htmlspecialchars($employee['employee_name'] . ' - ' . $employee['department']); ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Employee Name</label>
                                    <input type="text" name="employee_name" class="form-input" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Department</label>
                                    <input type="text" name="department" class="form-input" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Program Type</label>
                                    <select name="program_type" class="form-select" required>
                                        <option value="Fitness">Fitness</option>
                                        <option value="Mental Health">Mental Health</option>
                                        <option value="Nutrition">Nutrition</option>
                                        <option value="Preventive Care">Preventive Care</option>
                                        <option value="Health Screening">Health Screening</option>
                                        <option value="Other">Other</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Program Name</label>
                                    <input type="text" name="program_name" class="form-input" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Provider</label>
                                    <input type="text" name="provider" class="form-input" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Start Date</label>
                                    <input type="date" name="start_date" class="form-input" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">End Date</label>
                                    <input type="date" name="end_date" class="form-input">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Total Cost (₱)</label>
                                    <input type="number" name="cost" class="form-input" step="0.01" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Company Subsidy (₱)</label>
                                    <input type="number" name="company_subsidy" class="form-input" step="0.01" value="0">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Status</label>
                                    <select name="status" class="form-select" required>
                                        <option value="Enrolled">Enrolled</option>
                                        <option value="Completed">Completed</option>
                                        <option value="Cancelled">Cancelled</option>
                                        <option value="Pending">Pending</option>
                                    </select>
                                </div>
                                <div class="form-group" style="grid-column: 1 / -1;">
                                    <label class="form-label">Notes</label>
                                    <textarea name="notes" class="form-textarea" placeholder="Additional notes..."></textarea>
                                </div>
                            </div>
                            <div class="form-actions">
                                <button type="submit" name="add_wellness_program" class="btn btn-primary">
                                    <i class="fas fa-save"></i>
                                    Add Program
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- Wellness Programs Table -->
                    <div class="table-container">
                        <div class="table-header">
                            <h2 class="table-title">
                                <i class="fas fa-list"></i>
                                Wellness Programs
                            </h2>
                        </div>
                        <?php if ($wellness_programs_exists && $wellness_programs && $wellness_programs->num_rows > 0): ?>
                            <table>
                                <thead>
                                    <tr>
                                        <th>Employee</th>
                                        <th>Department</th>
                                        <th>Program Type</th>
                                        <th>Program Name</th>
                                        <th>Provider</th>
                                        <th>Start Date</th>
                                        <th>Cost</th>
                                        <th>Subsidy</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($program = $wellness_programs->fetch_assoc()): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($program['employee_name']); ?></td>
                                            <td><?php echo htmlspecialchars($program['department']); ?></td>
                                            <td><?php echo htmlspecialchars($program['program_type']); ?></td>
                                            <td><?php echo htmlspecialchars($program['program_name']); ?></td>
                                            <td><?php echo htmlspecialchars($program['provider']); ?></td>
                                            <td><?php echo $program['start_date']; ?></td>
                                            <td>₱<?php echo number_format($program['cost'], 2); ?></td>
                                            <td>₱<?php echo number_format($program['company_subsidy'], 2); ?></td>
                                            <td>
                                                <span class="status-badge status-<?php echo strtolower($program['status']); ?>">
                                                    <?php echo $program['status']; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="action-buttons">
                                                    <button class="btn btn-info btn-sm" onclick="updateWellnessStatus(<?php echo $program['id']; ?>, '<?php echo $program['status']; ?>')">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-heartbeat"></i>
                                <h3>No Wellness Programs Yet</h3>
                                <p>Add your first wellness program using the form above.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Status Update Modals -->
    <div id="allowanceStatusModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Update Allowance Status</h3>
                <button class="modal-close" onclick="closeModal('allowanceStatusModal')">&times;</button>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="allowance_id" id="allowance_id">
                <div class="form-group">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select" required>
                        <option value="Active">Active</option>
                        <option value="Utilized">Utilized</option>
                        <option value="Expired">Expired</option>
                        <option value="Cancelled">Cancelled</option>
                    </select>
                </div>
                <div class="form-actions">
                    <button type="submit" name="update_allowance_status" class="btn btn-primary">Update Status</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('allowanceStatusModal')">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <div id="reimbursementStatusModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Update Reimbursement Status</h3>
                <button class="modal-close" onclick="closeModal('reimbursementStatusModal')">&times;</button>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="reimbursement_id" id="reimbursement_id">
                <div class="form-group">
                    <label class="form-label">Status</label>
                    <select name="status" id="reimbursement_status" class="form-select" required onchange="toggleReimbursementFields()">
                        <option value="Pending">Pending</option>
                        <option value="Approved">Approved</option>
                        <option value="Rejected">Rejected</option>
                        <option value="Paid">Paid</option>
                    </select>
                </div>
                <div class="form-group" id="approvedAmountGroup" style="display: none;">
                    <label class="form-label">Approved Amount (₱)</label>
                    <input type="number" name="approved_amount" id="approved_amount" class="form-input" step="0.01">
                </div>
                <div class="form-group" id="approvedByGroup" style="display: none;">
                    <label class="form-label">Approved By</label>
                    <input type="text" name="approved_by" class="form-input">
                </div>
                <div class="form-actions">
                    <button type="submit" name="update_reimbursement_status" class="btn btn-primary">Update Status</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('reimbursementStatusModal')">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <div id="wellnessStatusModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Update Wellness Program Status</h3>
                <button class="modal-close" onclick="closeModal('wellnessStatusModal')">&times;</button>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="wellness_id" id="wellness_id">
                <div class="form-group">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select" required>
                        <option value="Enrolled">Enrolled</option>
                        <option value="Completed">Completed</option>
                        <option value="Cancelled">Cancelled</option>
                        <option value="Pending">Pending</option>
                    </select>
                </div>
                <div class="form-actions">
                    <button type="submit" name="update_wellness_status" class="btn btn-primary">Update Status</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('wellnessStatusModal')">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openTab(tabName) {
            // Hide all tab contents
            var tabContents = document.getElementsByClassName('tab-content');
            for (var i = 0; i < tabContents.length; i++) {
                tabContents[i].classList.remove('active');
            }

            // Remove active class from all tabs
            var tabs = document.getElementsByClassName('tab');
            for (var i = 0; i < tabs.length; i++) {
                tabs[i].classList.remove('active');
            }

            // Show the specific tab content and set tab as active
            document.getElementById(tabName).classList.add('active');
            event.currentTarget.classList.add('active');
        }

        function fillEmployeeInfo(select, formType) {
            var selectedOption = select.options[select.selectedIndex];
            if (selectedOption.value) {
                var employeeName = selectedOption.getAttribute('data-name');
                var department = selectedOption.getAttribute('data-dept');

                // Find the form inputs in the current tab
                var form = select.closest('form');
                form.querySelector('input[name="employee_name"]').value = employeeName;
                form.querySelector('input[name="department"]').value = department;
            }
        }

        function updateAllowanceStatus(allowanceId, currentStatus) {
            document.getElementById('allowance_id').value = allowanceId;
            document.querySelector('#allowanceStatusModal select[name="status"]').value = currentStatus;
            document.getElementById('allowanceStatusModal').style.display = 'flex';
        }

        function updateReimbursementStatus(reimbursementId, currentStatus, amount) {
            document.getElementById('reimbursement_id').value = reimbursementId;
            document.getElementById('reimbursement_status').value = currentStatus;
            document.getElementById('approved_amount').value = amount;
            toggleReimbursementFields();
            document.getElementById('reimbursementStatusModal').style.display = 'flex';
        }

        function updateWellnessStatus(wellnessId, currentStatus) {
            document.getElementById('wellness_id').value = wellnessId;
            document.querySelector('#wellnessStatusModal select[name="status"]').value = currentStatus;
            document.getElementById('wellnessStatusModal').style.display = 'flex';
        }

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        function toggleReimbursementFields() {
            var status = document.getElementById('reimbursement_status').value;
            var approvedAmountGroup = document.getElementById('approvedAmountGroup');
            var approvedByGroup = document.getElementById('approvedByGroup');

            if (status === 'Approved' || status === 'Paid') {
                approvedAmountGroup.style.display = 'block';
                approvedByGroup.style.display = 'block';
            } else {
                approvedAmountGroup.style.display = 'none';
                approvedByGroup.style.display = 'none';
            }
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            var modals = document.getElementsByClassName('modal');
            for (var i = 0; i < modals.length; i++) {
                if (event.target == modals[i]) {
                    modals[i].style.display = 'none';
                }
            }
        }
    </script>
</body>

</html>