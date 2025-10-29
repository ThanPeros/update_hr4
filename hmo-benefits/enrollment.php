<?php
// hmo-benefits-admin.php - HMO & Benefits Administration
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

// Define HMO providers
$hmo_providers = [
    'Maxicare' => 'Maxicare Healthcare Corporation',
    'Intellicare' => 'Intellicare',
    'Medicard' => 'Medicard Philippines, Inc.',
    'Avega' => 'Avega Managed Care, Inc.',
    'Caritas' => 'Caritas Health Shield',
    'Valucare' => 'Valucare Health System, Inc.',
    'PhilCare' => 'PhilCare',
    'AsianLife' => 'AsianLife Financial Assurance Corporation',
    'Cocolife' => 'Cocolife Healthcare',
    'Kaiser' => 'Kaiser International Healthgroup Inc.',
    'Other' => 'Other Provider'
];

// Define Benefit Providers
$benefit_providers = [
    'SSS' => 'Social Security System',
    'PhilHealth' => 'PhilHealth',
    'PagIBIG' => 'Pag-IBIG Fund',
    'AXA' => 'AXA Philippines',
    'SunLife' => 'Sun Life Financial',
    'Manulife' => 'Manulife Philippines',
    'Prulife' => 'Prulife UK',
    'BDO' => 'BDO Life',
    'BPI' => 'BPI AIA',
    'Maxicare' => 'Maxicare Healthcare Corporation',
    'Intellicare' => 'Intellicare',
    'Medicard' => 'Medicard Philippines, Inc.',
    'Other' => 'Other Provider'
];

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_enrollment'])) {
        addHMOEnrollment($conn, $_POST);
    } elseif (isset($_POST['update_enrollment'])) {
        updateHMOEnrollment($conn, $_POST);
    } elseif (isset($_POST['delete_enrollment'])) {
        deleteHMOEnrollment($conn, $_POST['enrollment_id']);
    } elseif (isset($_POST['add_benefit'])) {
        addBenefit($conn, $_POST);
    } elseif (isset($_POST['renew_enrollment'])) {
        renewHMOEnrollment($conn, $_POST['enrollment_id']);
    } elseif (isset($_POST['dismiss_alert'])) {
        dismissRenewalAlert($conn, $_POST['alert_id']);
    }
}

// Function to add HMO enrollment
function addHMOEnrollment($conn, $data)
{
    // Check if HMO table exists, create if not
    $table_exists = $conn->query("SHOW TABLES LIKE 'hmo_enrollments'")->num_rows > 0;

    if (!$table_exists) {
        // Create HMO enrollments table
        $create_table_sql = "
            CREATE TABLE hmo_enrollments (
                id INT AUTO_INCREMENT PRIMARY KEY,
                employee_id INT,
                employee_name VARCHAR(255),
                department VARCHAR(100),
                coverage_type ENUM('Individual', 'Family') DEFAULT 'Individual',
                hmo_provider VARCHAR(255),
                provider_plan VARCHAR(255),
                monthly_premium DECIMAL(10,2),
                enrollment_status ENUM('Active', 'Pending', 'Cancelled', 'Expired') DEFAULT 'Active',
                effective_date DATE,
                expiration_date DATE,
                dependents_count INT DEFAULT 0,
                renewal_reminder_sent BOOLEAN DEFAULT FALSE,
                provider_contact VARCHAR(255),
                provider_phone VARCHAR(50),
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            )
        ";
        if (!$conn->query($create_table_sql)) {
            $_SESSION['error_message'] = "Error creating HMO table: " . $conn->error;
            return;
        }
    }

    $sql = "INSERT INTO hmo_enrollments (employee_id, employee_name, department, coverage_type, hmo_provider, provider_plan, monthly_premium, enrollment_status, effective_date, expiration_date, dependents_count, provider_contact, provider_phone) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $_SESSION['error_message'] = "Error preparing statement: " . $conn->error;
        return;
    }

    $stmt->bind_param(
        "issssssdssiss",
        $data['employee_id'],
        $data['employee_name'],
        $data['department'],
        $data['coverage_type'],
        $data['hmo_provider'],
        $data['provider_plan'],
        $data['monthly_premium'],
        $data['enrollment_status'],
        $data['effective_date'],
        $data['expiration_date'],
        $data['dependents_count'],
        $data['provider_contact'],
        $data['provider_phone']
    );

    if ($stmt->execute()) {
        $_SESSION['success_message'] = "HMO enrollment added successfully!";
    } else {
        $_SESSION['error_message'] = "Error adding HMO enrollment: " . $stmt->error;
    }
    $stmt->close();
}

// Function to update HMO enrollment
function updateHMOEnrollment($conn, $data)
{
    $sql = "UPDATE hmo_enrollments SET 
            coverage_type = ?, 
            hmo_provider = ?, 
            provider_plan = ?,
            monthly_premium = ?, 
            enrollment_status = ?, 
            effective_date = ?, 
            expiration_date = ?, 
            dependents_count = ?,
            provider_contact = ?,
            provider_phone = ?
            WHERE id = ?";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $_SESSION['error_message'] = "Error preparing statement: " . $conn->error;
        return;
    }

    $stmt->bind_param(
        "sssdsssissi",
        $data['coverage_type'],
        $data['hmo_provider'],
        $data['provider_plan'],
        $data['monthly_premium'],
        $data['enrollment_status'],
        $data['effective_date'],
        $data['expiration_date'],
        $data['dependents_count'],
        $data['provider_contact'],
        $data['provider_phone'],
        $data['enrollment_id']
    );

    if ($stmt->execute()) {
        $_SESSION['success_message'] = "HMO enrollment updated successfully!";
    } else {
        $_SESSION['error_message'] = "Error updating HMO enrollment: " . $stmt->error;
    }
    $stmt->close();
}

// Function to delete HMO enrollment
function deleteHMOEnrollment($conn, $enrollment_id)
{
    $sql = "DELETE FROM hmo_enrollments WHERE id = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $_SESSION['error_message'] = "Error preparing statement: " . $conn->error;
        return;
    }

    $stmt->bind_param("i", $enrollment_id);

    if ($stmt->execute()) {
        $_SESSION['success_message'] = "HMO enrollment deleted successfully!";
    } else {
        $_SESSION['error_message'] = "Error deleting HMO enrollment: " . $stmt->error;
    }
    $stmt->close();
}

// Function to add benefit
function addBenefit($conn, $data)
{
    // Check if benefits table exists, create if not
    $table_exists = $conn->query("SHOW TABLES LIKE 'employee_benefits'")->num_rows > 0;

    if (!$table_exists) {
        // Create employee benefits table
        $create_table_sql = "
            CREATE TABLE employee_benefits (
                id INT AUTO_INCREMENT PRIMARY KEY,
                employee_id INT,
                employee_name VARCHAR(255),
                department VARCHAR(100),
                benefit_type ENUM('Health Insurance', 'Life Insurance', 'Retirement', 'Dental', 'Vision', 'Government Mandated', 'Other') DEFAULT 'Health Insurance',
                provider VARCHAR(255),
                provider_plan VARCHAR(255),
                coverage_amount DECIMAL(10,2),
                employee_contribution DECIMAL(10,2),
                employer_contribution DECIMAL(10,2),
                effective_date DATE,
                expiration_date DATE,
                status ENUM('Active', 'Pending', 'Cancelled') DEFAULT 'Active',
                provider_contact VARCHAR(255),
                provider_phone VARCHAR(50),
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ";
        if (!$conn->query($create_table_sql)) {
            $_SESSION['error_message'] = "Error creating benefits table: " . $conn->error;
            return;
        }
    }

    $sql = "INSERT INTO employee_benefits (employee_id, employee_name, department, benefit_type, provider, provider_plan, coverage_amount, employee_contribution, employer_contribution, effective_date, expiration_date, status, provider_contact, provider_phone) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $_SESSION['error_message'] = "Error preparing statement: " . $conn->error;
        return;
    }

    $stmt->bind_param(
        "issssssddddssss",
        $data['employee_id'],
        $data['employee_name'],
        $data['department'],
        $data['benefit_type'],
        $data['provider'],
        $data['provider_plan'],
        $data['coverage_amount'],
        $data['employee_contribution'],
        $data['employer_contribution'],
        $data['effective_date'],
        $data['expiration_date'],
        $data['status'],
        $data['provider_contact'],
        $data['provider_phone']
    );

    if ($stmt->execute()) {
        $_SESSION['success_message'] = "Benefit added successfully!";
    } else {
        $_SESSION['error_message'] = "Error adding benefit: " . $stmt->error;
    }
    $stmt->close();
}

// Function to renew HMO enrollment
function renewHMOEnrollment($conn, $enrollment_id)
{
    // Get current enrollment details
    $sql = "SELECT * FROM hmo_enrollments WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $enrollment_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $enrollment = $result->fetch_assoc();
    $stmt->close();

    if ($enrollment) {
        // Calculate new expiration date (1 year from current expiration)
        $current_expiration = new DateTime($enrollment['expiration_date']);
        $new_expiration = $current_expiration->modify('+1 year')->format('Y-m-d');

        // Update enrollment with new expiration date and reset reminder
        $sql = "UPDATE hmo_enrollments SET 
                expiration_date = ?, 
                enrollment_status = 'Active',
                renewal_reminder_sent = FALSE,
                updated_at = CURRENT_TIMESTAMP 
                WHERE id = ?";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("si", $new_expiration, $enrollment_id);

        if ($stmt->execute()) {
            $_SESSION['success_message'] = "HMO enrollment renewed successfully! New expiration date: " . $new_expiration;
        } else {
            $_SESSION['error_message'] = "Error renewing HMO enrollment: " . $stmt->error;
        }
        $stmt->close();
    }
}

// Function to dismiss renewal alert
function dismissRenewalAlert($conn, $alert_id)
{
    // In a real system, you might have a separate alerts table
    // For now, we'll mark the renewal reminder as sent
    $sql = "UPDATE hmo_enrollments SET renewal_reminder_sent = TRUE WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $alert_id);

    if ($stmt->execute()) {
        $_SESSION['success_message'] = "Alert dismissed successfully!";
    } else {
        $_SESSION['error_message'] = "Error dismissing alert: " . $stmt->error;
    }
    $stmt->close();
}

// Function to check for expiring HMO contracts
function getExpiringContracts($conn, $days_threshold = 30)
{
    $future_date = date('Y-m-d', strtotime("+$days_threshold days"));
    $today = date('Y-m-d');

    $sql = "SELECT * FROM hmo_enrollments 
            WHERE expiration_date BETWEEN ? AND ? 
            AND enrollment_status = 'Active'
            AND renewal_reminder_sent = FALSE
            ORDER BY expiration_date ASC";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ss", $today, $future_date);
    $stmt->execute();
    $result = $stmt->get_result();
    $expiring_contracts = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $expiring_contracts;
}

// Function to get expired contracts
function getExpiredContracts($conn)
{
    $today = date('Y-m-d');

    $sql = "SELECT * FROM hmo_enrollments 
            WHERE expiration_date < ? 
            AND enrollment_status = 'Active'
            ORDER BY expiration_date ASC";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $today);
    $stmt->execute();
    $result = $stmt->get_result();
    $expired_contracts = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $expired_contracts;
}

// Get employees for dropdown - using dynamic field detection
$employees_query = "SELECT id, department, $name_select FROM employees ORDER BY employee_name";
$employees = $conn->query($employees_query);

if (!$employees) {
    // Fallback if the query fails
    $employees = $conn->query("SELECT id, 'General' as department, CONCAT('Employee ', id) as employee_name FROM employees ORDER BY id");
}

// Check if HMO table exists before querying it
$hmo_table_exists = $conn->query("SHOW TABLES LIKE 'hmo_enrollments'")->num_rows > 0;
if ($hmo_table_exists) {
    $hmo_enrollments = $conn->query("
        SELECT h.* 
        FROM hmo_enrollments h 
        ORDER BY h.enrollment_status, h.department
    ");

    // Get renewal alerts
    $expiring_contracts = getExpiringContracts($conn);
    $expired_contracts = getExpiredContracts($conn);
    $total_renewal_alerts = count($expiring_contracts) + count($expired_contracts);
} else {
    $hmo_enrollments = false;
    $expiring_contracts = [];
    $expired_contracts = [];
    $total_renewal_alerts = 0;
}

// Check if benefits table exists before querying it
$benefits_table_exists = $conn->query("SHOW TABLES LIKE 'employee_benefits'")->num_rows > 0;
if ($benefits_table_exists) {
    $employee_benefits = $conn->query("
        SELECT b.* 
        FROM employee_benefits b 
        ORDER BY b.status, b.department
    ");
} else {
    $employee_benefits = false;
}

// Get statistics
$total_employees = $conn->query("SELECT COUNT(*) as count FROM employees")->fetch_assoc()['count'];

// Check if HMO table exists for stats
if ($hmo_table_exists) {
    $hmo_stats_result = $conn->query("
        SELECT 
            COUNT(*) as total_enrollments,
            COUNT(DISTINCT employee_id) as enrolled_employees,
            COUNT(CASE WHEN coverage_type = 'Family' THEN 1 END) as family_coverage,
            COUNT(CASE WHEN coverage_type = 'Individual' THEN 1 END) as individual_coverage,
            COUNT(CASE WHEN enrollment_status = 'Active' THEN 1 END) as active_enrollments,
            COALESCE(AVG(monthly_premium), 0) as avg_premium,
            COALESCE(SUM(monthly_premium), 0) as total_monthly_cost,
            COUNT(DISTINCT hmo_provider) as total_providers
        FROM hmo_enrollments
    ");
    $hmo_stats = $hmo_stats_result ? $hmo_stats_result->fetch_assoc() : [
        'total_enrollments' => 0,
        'enrolled_employees' => 0,
        'family_coverage' => 0,
        'individual_coverage' => 0,
        'active_enrollments' => 0,
        'avg_premium' => 0,
        'total_monthly_cost' => 0,
        'total_providers' => 0
    ];
} else {
    $hmo_stats = [
        'total_enrollments' => 0,
        'enrolled_employees' => 0,
        'family_coverage' => 0,
        'individual_coverage' => 0,
        'active_enrollments' => 0,
        'avg_premium' => 0,
        'total_monthly_cost' => 0,
        'total_providers' => 0
    ];
}

// Check if benefits table exists for stats
if ($benefits_table_exists) {
    $benefits_stats_result = $conn->query("
        SELECT 
            COUNT(*) as total_benefits,
            COUNT(DISTINCT employee_id) as employees_with_benefits,
            COUNT(CASE WHEN status = 'Active' THEN 1 END) as active_benefits,
            COALESCE(SUM(coverage_amount), 0) as total_coverage,
            COALESCE(SUM(employer_contribution), 0) as total_employer_cost,
            COUNT(DISTINCT provider) as total_providers
        FROM employee_benefits
    ");
    $benefits_stats = $benefits_stats_result ? $benefits_stats_result->fetch_assoc() : [
        'total_benefits' => 0,
        'employees_with_benefits' => 0,
        'active_benefits' => 0,
        'total_coverage' => 0,
        'total_employer_cost' => 0,
        'total_providers' => 0
    ];
} else {
    $benefits_stats = [
        'total_benefits' => 0,
        'employees_with_benefits' => 0,
        'active_benefits' => 0,
        'total_coverage' => 0,
        'total_employer_cost' => 0,
        'total_providers' => 0
    ];
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HMO & Benefits Administration | HR System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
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

        /* Renewal Alerts Section */
        .alerts-container {
            padding: 1.5rem;
        }

        .alert-card {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            padding: 1.5rem;
            margin-bottom: 1rem;
            border-left: 4px solid var(--warning-color);
            transition: all 0.3s;
        }

        body.dark-mode .alert-card {
            background: var(--dark-card);
        }

        .alert-card.expired {
            border-left-color: var(--danger-color);
        }

        .alert-card.warning {
            border-left-color: var(--warning-color);
        }

        .alert-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }

        .alert-title {
            font-size: 1.1rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .alert-content {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .alert-info {
            display: flex;
            flex-direction: column;
        }

        .alert-label {
            font-size: 0.8rem;
            color: #6c757d;
            font-weight: 600;
            text-transform: uppercase;
        }

        body.dark-mode .alert-label {
            color: #a0aec0;
        }

        .alert-value {
            font-weight: 600;
            font-size: 1rem;
        }

        .days-remaining {
            font-weight: 700;
            font-size: 1.1rem;
        }

        .days-remaining.expired {
            color: var(--danger-color);
        }

        .days-remaining.warning {
            color: var(--warning-color);
        }

        .alert-actions {
            display: flex;
            gap: 0.5rem;
            justify-content: flex-end;
        }

        .no-alerts {
            text-align: center;
            padding: 2rem;
            color: #6c757d;
        }

        body.dark-mode .no-alerts {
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
        .form-select {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #e3e6f0;
            border-radius: var(--border-radius);
            font-size: 1rem;
            transition: all 0.3s;
        }

        body.dark-mode .form-input,
        body.dark-mode .form-select {
            background: #2d3748;
            border-color: #4a5568;
            color: white;
        }

        .form-input:focus,
        .form-select:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(78, 115, 223, 0.1);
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

        .status-active {
            background: #d1f2eb;
            color: #1cc88a;
        }

        .status-pending {
            background: #fef5e7;
            color: #f6c23e;
        }

        .status-cancelled {
            background: #fde8e8;
            color: #e74a3b;
        }

        .action-buttons {
            display: flex;
            gap: 0.5rem;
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

        .provider-info {
            background: #f8f9fc;
            padding: 1rem;
            border-radius: var(--border-radius);
            margin-bottom: 1rem;
            border-left: 4px solid var(--info-color);
        }

        body.dark-mode .provider-info {
            background: #2d3748;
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
                min-width: 800px;
            }

            .alert-content {
                grid-template-columns: 1fr;
            }

            .alert-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
            }

            .alert-actions {
                justify-content: flex-start;
                width: 100%;
            }
        }

        @media(max-width:480px) {
            .main-content {
                padding: 0.8rem;
            }

            .stats-container {
                grid-template-columns: 1fr;
            }

            .action-buttons {
                flex-direction: column;
            }

            .alert-actions {
                flex-direction: column;
            }
        }
    </style>
</head>

<body class="<?php echo $currentTheme === 'dark' ? 'dark-mode' : ''; ?>">

    <!-- Main Content -->
    <div class="main-content">
        <div class="content-area">
            <!-- Page Header -->
            <div class="page-header">
                <h1 class="page-title">
                    <i class="fas fa-heartbeat"></i>
                    HMO & Benefits Administration
                </h1>
                <p class="page-subtitle">Manage employee HMO enrollments and benefits administration</p>
            </div>

            <!-- Navigation -->
            <div class="nav-container">
                <nav class="nav-breadcrumb">
                    <a href="../hr-dashboard/index.php" class="nav-link">
                        <i class="fas fa-home"></i>
                        Dashboard
                    </a>
                    <i class="fas fa-chevron-right"></i>
                    <span>HMO & Benefits Administration</span>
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

            <!-- Renewal Alerts Section -->
            <?php if ($total_renewal_alerts > 0): ?>
                <div class="alerts-container">
                    <div class="form-container">
                        <div class="form-header">
                            <h2 class="form-title">
                                <i class="fas fa-exclamation-triangle"></i>
                                Contract Renewal Alerts
                                <span class="status-badge status-pending" style="margin-left: 10px;">
                                    <?php echo $total_renewal_alerts; ?> Alert(s)
                                </span>
                            </h2>
                        </div>

                        <!-- Expired Contracts -->
                        <?php foreach ($expired_contracts as $contract): ?>
                            <div class="alert-card expired">
                                <div class="alert-header">
                                    <h3 class="alert-title">
                                        <i class="fas fa-times-circle"></i>
                                        Contract Expired
                                    </h3>
                                    <span class="days-remaining expired">EXPIRED</span>
                                </div>
                                <div class="alert-content">
                                    <div class="alert-info">
                                        <span class="alert-label">Employee</span>
                                        <span class="alert-value"><?php echo htmlspecialchars($contract['employee_name']); ?></span>
                                    </div>
                                    <div class="alert-info">
                                        <span class="alert-label">Provider</span>
                                        <span class="alert-value"><?php echo htmlspecialchars($contract['hmo_provider']); ?></span>
                                    </div>
                                    <div class="alert-info">
                                        <span class="alert-label">Expiration Date</span>
                                        <span class="alert-value"><?php echo $contract['expiration_date']; ?></span>
                                    </div>
                                    <div class="alert-info">
                                        <span class="alert-label">Coverage Type</span>
                                        <span class="alert-value"><?php echo htmlspecialchars($contract['coverage_type']); ?></span>
                                    </div>
                                </div>
                                <div class="alert-actions">
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="enrollment_id" value="<?php echo $contract['id']; ?>">
                                        <button type="submit" name="renew_enrollment" class="btn btn-success btn-sm">
                                            <i class="fas fa-sync-alt"></i> Renew Now
                                        </button>
                                    </form>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="alert_id" value="<?php echo $contract['id']; ?>">
                                        <button type="submit" name="dismiss_alert" class="btn btn-secondary btn-sm">
                                            <i class="fas fa-times"></i> Dismiss
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <!-- Expiring Contracts -->
                        <?php foreach ($expiring_contracts as $contract):
                            $expiration_date = new DateTime($contract['expiration_date']);
                            $today = new DateTime();
                            $days_remaining = $today->diff($expiration_date)->days;
                        ?>
                            <div class="alert-card warning">
                                <div class="alert-header">
                                    <h3 class="alert-title">
                                        <i class="fas fa-exclamation-circle"></i>
                                        Contract Expiring Soon
                                    </h3>
                                    <span class="days-remaining warning"><?php echo $days_remaining; ?> days left</span>
                                </div>
                                <div class="alert-content">
                                    <div class="alert-info">
                                        <span class="alert-label">Employee</span>
                                        <span class="alert-value"><?php echo htmlspecialchars($contract['employee_name']); ?></span>
                                    </div>
                                    <div class="alert-info">
                                        <span class="alert-label">Provider</span>
                                        <span class="alert-value"><?php echo htmlspecialchars($contract['hmo_provider']); ?></span>
                                    </div>
                                    <div class="alert-info">
                                        <span class="alert-label">Expiration Date</span>
                                        <span class="alert-value"><?php echo $contract['expiration_date']; ?></span>
                                    </div>
                                    <div class="alert-info">
                                        <span class="alert-label">Premium</span>
                                        <span class="alert-value">₱<?php echo number_format($contract['monthly_premium'], 2); ?></span>
                                    </div>
                                </div>
                                <div class="alert-actions">
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="enrollment_id" value="<?php echo $contract['id']; ?>">
                                        <button type="submit" name="renew_enrollment" class="btn btn-primary btn-sm">
                                            <i class="fas fa-sync-alt"></i> Renew
                                        </button>
                                    </form>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="alert_id" value="<?php echo $contract['id']; ?>">
                                        <button type="submit" name="dismiss_alert" class="btn btn-secondary btn-sm">
                                            <i class="fas fa-times"></i> Dismiss
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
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
                    <div class="stat-value"><?php echo $hmo_stats['enrolled_employees']; ?></div>
                    <div class="stat-label">HMO Enrolled</div>
                    <i class="fas fa-user-check" style="float: right; color: #1cc88a; font-size: 1.5rem;"></i>
                </div>
                <div class="stat-card info">
                    <div class="stat-value"><?php echo $benefits_stats['employees_with_benefits']; ?></div>
                    <div class="stat-label">With Benefits</div>
                    <i class="fas fa-shield-alt" style="float: right; color: #36b9cc; font-size: 1.5rem;"></i>
                </div>
                <div class="stat-card <?php echo $total_renewal_alerts > 0 ? 'danger' : 'purple'; ?>">
                    <div class="stat-value"><?php echo $total_renewal_alerts; ?></div>
                    <div class="stat-label">Renewal Alerts</div>
                    <i class="fas fa-exclamation-triangle" style="float: right; color: <?php echo $total_renewal_alerts > 0 ? '#e74a3b' : '#6f42c1'; ?>; font-size: 1.5rem;"></i>
                </div>
            </div>

            <!-- Provider Statistics -->
            <div class="stats-container">
                <div class="stat-card teal">
                    <div class="stat-value"><?php echo $hmo_stats['total_providers']; ?></div>
                    <div class="stat-label">HMO Providers</div>
                    <i class="fas fa-hospital" style="float: right; color: #20c9a6; font-size: 1.5rem;"></i>
                </div>
                <div class="stat-card orange">
                    <div class="stat-value"><?php echo $benefits_stats['total_providers']; ?></div>
                    <div class="stat-label">Benefit Providers</div>
                    <i class="fas fa-building" style="float: right; color: #fd7e14; font-size: 1.5rem;"></i>
                </div>
                <div class="stat-card warning">
                    <div class="stat-value"><?php echo $hmo_stats['family_coverage']; ?></div>
                    <div class="stat-label">Family Coverage</div>
                    <i class="fas fa-users" style="float: right; color: #f6c23e; font-size: 1.5rem;"></i>
                </div>
                <div class="stat-card danger">
                    <div class="stat-value">₱<?php echo number_format($hmo_stats['avg_premium'], 2); ?></div>
                    <div class="stat-label">Avg Premium</div>
                    <i class="fas fa-chart-bar" style="float: right; color: #e74a3b; font-size: 1.5rem;"></i>
                </div>
            </div>

            <!-- Tabs -->
            <div class="tabs-container">
                <div class="tabs">
                    <button class="tab active" onclick="openTab('hmo-tab')">
                        <i class="fas fa-heartbeat"></i>
                        HMO Enrollment
                    </button>
                    <button class="tab" onclick="openTab('benefits-tab')">
                        <i class="fas fa-shield-alt"></i>
                        Benefits Management
                    </button>
                </div>

                <!-- HMO Enrollment Tab -->
                <div id="hmo-tab" class="tab-content active">
                    <!-- Add HMO Enrollment Form -->
                    <div class="form-container">
                        <div class="form-header">
                            <h2 class="form-title">
                                <i class="fas fa-plus-circle"></i>
                                Add New HMO Enrollment
                            </h2>
                        </div>
                        <form method="POST" action="">
                            <div class="form-grid">
                                <div class="form-group">
                                    <label class="form-label">Employee</label>
                                    <select name="employee_id" class="form-select" required onchange="fillEmployeeInfo(this)">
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
                                    <label class="form-label">Coverage Type</label>
                                    <select name="coverage_type" class="form-select" required>
                                        <option value="Individual">Individual</option>
                                        <option value="Family">Family</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">HMO Provider</label>
                                    <select name="hmo_provider" class="form-select" required onchange="toggleCustomProvider(this, 'hmo')">
                                        <?php foreach ($hmo_providers as $key => $value): ?>
                                            <option value="<?php echo $key; ?>"><?php echo $value; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group" id="custom-hmo-provider" style="display: none;">
                                    <label class="form-label">Custom Provider Name</label>
                                    <input type="text" name="custom_hmo_provider" class="form-input" placeholder="Enter custom provider name">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Provider Plan</label>
                                    <input type="text" name="provider_plan" class="form-input" placeholder="e.g., Platinum, Gold, Silver">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Monthly Premium (₱)</label>
                                    <input type="number" name="monthly_premium" class="form-input" step="0.01" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Enrollment Status</label>
                                    <select name="enrollment_status" class="form-select" required>
                                        <option value="Active">Active</option>
                                        <option value="Pending">Pending</option>
                                        <option value="Cancelled">Cancelled</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Effective Date</label>
                                    <input type="date" name="effective_date" class="form-input" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Expiration Date</label>
                                    <input type="date" name="expiration_date" class="form-input">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Dependents Count</label>
                                    <input type="number" name="dependents_count" class="form-input" value="0" min="0">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Provider Contact Person</label>
                                    <input type="text" name="provider_contact" class="form-input" placeholder="Contact person name">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Provider Phone</label>
                                    <input type="text" name="provider_phone" class="form-input" placeholder="Provider contact number">
                                </div>
                            </div>
                            <div class="form-actions">
                                <button type="submit" name="add_enrollment" class="btn btn-primary">
                                    <i class="fas fa-save"></i>
                                    Add Enrollment
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- HMO Enrollments Table -->
                    <div class="table-container">
                        <div class="table-header">
                            <h2 class="table-title">
                                <i class="fas fa-list"></i>
                                HMO Enrollments
                            </h2>
                        </div>
                        <?php if ($hmo_table_exists && $hmo_enrollments && $hmo_enrollments->num_rows > 0): ?>
                            <table>
                                <thead>
                                    <tr>
                                        <th>Employee</th>
                                        <th>Department</th>
                                        <th>Provider</th>
                                        <th>Plan</th>
                                        <th>Coverage</th>
                                        <th>Premium</th>
                                        <th>Status</th>
                                        <th>Effective Date</th>
                                        <th>Expiration Date</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($enrollment = $hmo_enrollments->fetch_assoc()): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($enrollment['employee_name']); ?></td>
                                            <td><?php echo htmlspecialchars($enrollment['department']); ?></td>
                                            <td><?php echo htmlspecialchars($enrollment['hmo_provider']); ?></td>
                                            <td><?php echo htmlspecialchars($enrollment['provider_plan'] ?? 'N/A'); ?></td>
                                            <td><?php echo htmlspecialchars($enrollment['coverage_type']); ?></td>
                                            <td>₱<?php echo number_format($enrollment['monthly_premium'], 2); ?></td>
                                            <td>
                                                <span class="status-badge status-<?php echo strtolower($enrollment['enrollment_status']); ?>">
                                                    <?php echo $enrollment['enrollment_status']; ?>
                                                </span>
                                            </td>
                                            <td><?php echo $enrollment['effective_date']; ?></td>
                                            <td><?php echo $enrollment['expiration_date']; ?></td>
                                            <td>
                                                <div class="action-buttons">
                                                    <button class="btn btn-info btn-sm" onclick="editEnrollment(<?php echo $enrollment['id']; ?>)">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <form method="POST" style="display: inline;">
                                                        <input type="hidden" name="enrollment_id" value="<?php echo $enrollment['id']; ?>">
                                                        <button type="submit" name="delete_enrollment" class="btn btn-danger btn-sm" onclick="return confirm('Are you sure you want to delete this enrollment?')">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-inbox"></i>
                                <h3>No HMO Enrollments Yet</h3>
                                <p>Add your first HMO enrollment using the form above.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Benefits Management Tab -->
                <div id="benefits-tab" class="tab-content">
                    <!-- Add Benefit Form -->
                    <div class="form-container">
                        <div class="form-header">
                            <h2 class="form-title">
                                <i class="fas fa-plus-circle"></i>
                                Add New Benefit
                            </h2>
                        </div>
                        <form method="POST" action="">
                            <div class="form-grid">
                                <div class="form-group">
                                    <label class="form-label">Employee</label>
                                    <select name="employee_id" class="form-select" required onchange="fillEmployeeInfo(this)">
                                        <option value="">Select Employee</option>
                                        <?php
                                        // Reset pointer for employees query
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
                                    <label class="form-label">Benefit Type</label>
                                    <select name="benefit_type" class="form-select" required>
                                        <option value="Health Insurance">Health Insurance</option>
                                        <option value="Life Insurance">Life Insurance</option>
                                        <option value="Retirement">Retirement</option>
                                        <option value="Dental">Dental</option>
                                        <option value="Vision">Vision</option>
                                        <option value="Government Mandated">Government Mandated</option>
                                        <option value="Other">Other</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Provider</label>
                                    <select name="provider" class="form-select" required onchange="toggleCustomProvider(this, 'benefit')">
                                        <?php foreach ($benefit_providers as $key => $value): ?>
                                            <option value="<?php echo $key; ?>"><?php echo $value; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group" id="custom-benefit-provider" style="display: none;">
                                    <label class="form-label">Custom Provider Name</label>
                                    <input type="text" name="custom_provider" class="form-input" placeholder="Enter custom provider name">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Provider Plan</label>
                                    <input type="text" name="provider_plan" class="form-input" placeholder="e.g., Comprehensive, Basic, Executive">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Coverage Amount (₱)</label>
                                    <input type="number" name="coverage_amount" class="form-input" step="0.01" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Employee Contribution (₱)</label>
                                    <input type="number" name="employee_contribution" class="form-input" step="0.01" value="0">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Employer Contribution (₱)</label>
                                    <input type="number" name="employer_contribution" class="form-input" step="0.01" value="0">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Effective Date</label>
                                    <input type="date" name="effective_date" class="form-input" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Expiration Date</label>
                                    <input type="date" name="expiration_date" class="form-input">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Status</label>
                                    <select name="status" class="form-select" required>
                                        <option value="Active">Active</option>
                                        <option value="Pending">Pending</option>
                                        <option value="Cancelled">Cancelled</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Provider Contact Person</label>
                                    <input type="text" name="provider_contact" class="form-input" placeholder="Contact person name">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Provider Phone</label>
                                    <input type="text" name="provider_phone" class="form-input" placeholder="Provider contact number">
                                </div>
                            </div>
                            <div class="form-actions">
                                <button type="submit" name="add_benefit" class="btn btn-primary">
                                    <i class="fas fa-save"></i>
                                    Add Benefit
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- Benefits Table -->
                    <div class="table-container">
                        <div class="table-header">
                            <h2 class="table-title">
                                <i class="fas fa-list"></i>
                                Employee Benefits
                            </h2>
                        </div>
                        <?php if ($benefits_table_exists && $employee_benefits && $employee_benefits->num_rows > 0): ?>
                            <table>
                                <thead>
                                    <tr>
                                        <th>Employee</th>
                                        <th>Department</th>
                                        <th>Benefit Type</th>
                                        <th>Provider</th>
                                        <th>Plan</th>
                                        <th>Coverage</th>
                                        <th>Employer Cost</th>
                                        <th>Status</th>
                                        <th>Effective Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($benefit = $employee_benefits->fetch_assoc()): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($benefit['employee_name']); ?></td>
                                            <td><?php echo htmlspecialchars($benefit['department']); ?></td>
                                            <td><?php echo htmlspecialchars($benefit['benefit_type']); ?></td>
                                            <td><?php echo htmlspecialchars($benefit['provider']); ?></td>
                                            <td><?php echo htmlspecialchars($benefit['provider_plan'] ?? 'N/A'); ?></td>
                                            <td>₱<?php echo number_format($benefit['coverage_amount'], 2); ?></td>
                                            <td>₱<?php echo number_format($benefit['employer_contribution'], 2); ?></td>
                                            <td>
                                                <span class="status-badge status-<?php echo strtolower($benefit['status']); ?>">
                                                    <?php echo $benefit['status']; ?>
                                                </span>
                                            </td>
                                            <td><?php echo $benefit['effective_date']; ?></td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-inbox"></i>
                                <h3>No Benefits Yet</h3>
                                <p>Add your first benefit using the form above.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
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

        function editEnrollment(enrollmentId) {
            // Implementation for editing enrollment
            alert('Edit enrollment with ID: ' + enrollmentId);
            // You would typically show a modal or redirect to an edit page
        }

        function fillEmployeeInfo(select) {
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

        function toggleCustomProvider(select, type) {
            var customField = document.getElementById('custom-' + type + '-provider');
            if (select.value === 'Other') {
                customField.style.display = 'block';
            } else {
                customField.style.display = 'none';
            }
        }

        // Handle form submission for custom providers
        document.addEventListener('DOMContentLoaded', function() {
            var forms = document.querySelectorAll('form');
            forms.forEach(function(form) {
                form.addEventListener('submit', function(e) {
                    var hmoProviderSelect = form.querySelector('select[name="hmo_provider"]');
                    var benefitProviderSelect = form.querySelector('select[name="provider"]');

                    // Handle HMO custom provider
                    if (hmoProviderSelect && hmoProviderSelect.value === 'Other') {
                        var customHmoInput = form.querySelector('input[name="custom_hmo_provider"]');
                        if (customHmoInput && customHmoInput.value) {
                            // Create a hidden input to override the provider value
                            var hiddenInput = document.createElement('input');
                            hiddenInput.type = 'hidden';
                            hiddenInput.name = 'hmo_provider';
                            hiddenInput.value = customHmoInput.value;
                            form.appendChild(hiddenInput);
                        }
                    }

                    // Handle benefit custom provider
                    if (benefitProviderSelect && benefitProviderSelect.value === 'Other') {
                        var customBenefitInput = form.querySelector('input[name="custom_provider"]');
                        if (customBenefitInput && customBenefitInput.value) {
                            // Create a hidden input to override the provider value
                            var hiddenInput = document.createElement('input');
                            hiddenInput.type = 'hidden';
                            hiddenInput.name = 'provider';
                            hiddenInput.value = customBenefitInput.value;
                            form.appendChild(hiddenInput);
                        }
                    }
                });
            });
        });
    </script>
</body>

</html>