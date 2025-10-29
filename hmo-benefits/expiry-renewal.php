<?php
// hmo-renewals.php - HMO Contract Renewal & Expiry Tracking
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

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_renewal'])) {
        addRenewalRecord($conn, $_POST);
    } elseif (isset($_POST['update_renewal_status'])) {
        updateRenewalStatus($conn, $_POST);
    } elseif (isset($_POST['send_reminder'])) {
        sendRenewalReminder($conn, $_POST);
    } elseif (isset($_POST['bulk_renew'])) {
        bulkRenewContracts($conn, $_POST);
    } elseif (isset($_POST['add_provider'])) {
        addHMOProvider($conn, $_POST);
    } elseif (isset($_POST['update_provider'])) {
        updateHMOProvider($conn, $_POST);
    } elseif (isset($_POST['add_enrollment'])) {
        addHMOEnrollment($conn, $_POST);
    }
}

// Function to add HMO enrollment
function addHMOEnrollment($conn, $data)
{
    // Handle custom provider
    $hmo_provider = $data['hmo_provider'];
    if ($hmo_provider === 'Other' && !empty($data['custom_hmo_provider'])) {
        $hmo_provider = $data['custom_hmo_provider'];
    }

    $sql = "INSERT INTO hmo_enrollments (employee_id, employee_name, department, hmo_provider, provider_plan, coverage_type, monthly_premium, enrollment_status, effective_date, expiration_date, dependents_count, provider_contact, provider_phone) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $_SESSION['error_message'] = "Error preparing statement: " . $conn->error;
        return;
    }

    $stmt->bind_param(
        "isssssdsssiss",
        $data['employee_id'],
        $data['employee_name'],
        $data['department'],
        $hmo_provider,
        $data['provider_plan'],
        $data['coverage_type'],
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

// Function to add HMO provider
function addHMOProvider($conn, $data)
{
    $sql = "INSERT INTO hmo_providers (provider_name, status) VALUES (?, ?)";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $_SESSION['error_message'] = "Error preparing statement: " . $conn->error;
        return;
    }

    $status = 'Active';
    $stmt->bind_param("ss", $data['provider_name'], $status);

    if ($stmt->execute()) {
        $_SESSION['success_message'] = "HMO provider added successfully!";
    } else {
        $_SESSION['error_message'] = "Error adding HMO provider: " . $stmt->error;
    }
    $stmt->close();
}

// Function to update HMO provider
function updateHMOProvider($conn, $data)
{
    $sql = "UPDATE hmo_providers SET provider_name = ?, status = ? WHERE id = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $_SESSION['error_message'] = "Error preparing statement: " . $conn->error;
        return;
    }

    $stmt->bind_param("ssi", $data['provider_name'], $data['status'], $data['provider_id']);

    if ($stmt->execute()) {
        $_SESSION['success_message'] = "HMO provider updated successfully!";
    } else {
        $_SESSION['error_message'] = "Error updating HMO provider: " . $stmt->error;
    }
    $stmt->close();
}

// Function to add renewal record
function addRenewalRecord($conn, $data)
{
    // Check if renewals table exists, create if not
    $table_exists = $conn->query("SHOW TABLES LIKE 'hmo_renewals'")->num_rows > 0;

    if (!$table_exists) {
        $create_table_sql = "
            CREATE TABLE hmo_renewals (
                id INT AUTO_INCREMENT PRIMARY KEY,
                employee_id INT,
                employee_name VARCHAR(255),
                department VARCHAR(100),
                hmo_provider VARCHAR(255),
                provider_plan VARCHAR(255),
                coverage_type ENUM('Individual', 'Family') DEFAULT 'Individual',
                current_contract_no VARCHAR(100),
                current_start_date DATE,
                current_end_date DATE,
                renewal_contract_no VARCHAR(100),
                renewal_start_date DATE,
                renewal_end_date DATE,
                premium_amount DECIMAL(10,2),
                renewal_status ENUM('Active', 'Pending Renewal', 'Renewed', 'Expired', 'Cancelled', 'Under Review') DEFAULT 'Active',
                renewal_priority ENUM('Low', 'Medium', 'High', 'Critical') DEFAULT 'Medium',
                days_until_expiry INT,
                last_reminder_sent DATE,
                next_reminder_date DATE,
                renewal_notes TEXT,
                provider_contact VARCHAR(255),
                provider_phone VARCHAR(50),
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            )
        ";
        if (!$conn->query($create_table_sql)) {
            $_SESSION['error_message'] = "Error creating renewals table: " . $conn->error;
            return;
        }
    }

    // Handle custom provider
    $hmo_provider = $data['hmo_provider'];
    if ($hmo_provider === 'Other' && !empty($data['custom_hmo_provider'])) {
        $hmo_provider = $data['custom_hmo_provider'];
    }

    // Calculate days until expiry
    $current_end_date = new DateTime($data['current_end_date']);
    $today = new DateTime();
    $days_until_expiry = $current_end_date->diff($today)->days;
    $days_until_expiry = $current_end_date > $today ? $days_until_expiry : -$days_until_expiry;

    // Determine renewal priority based on days until expiry
    if ($days_until_expiry <= 30) {
        $renewal_priority = 'Critical';
    } elseif ($days_until_expiry <= 60) {
        $renewal_priority = 'High';
    } elseif ($days_until_expiry <= 90) {
        $renewal_priority = 'Medium';
    } else {
        $renewal_priority = 'Low';
    }

    // Determine renewal status based on days until expiry
    if ($days_until_expiry <= 0) {
        $renewal_status = 'Expired';
    } elseif ($days_until_expiry <= 30) {
        $renewal_status = 'Pending Renewal';
    } else {
        $renewal_status = 'Active';
    }

    $sql = "INSERT INTO hmo_renewals (employee_id, employee_name, department, hmo_provider, provider_plan, coverage_type, current_contract_no, current_start_date, current_end_date, renewal_contract_no, renewal_start_date, renewal_end_date, premium_amount, renewal_status, renewal_priority, days_until_expiry, renewal_notes, provider_contact, provider_phone) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $_SESSION['error_message'] = "Error preparing statement: " . $conn->error;
        return;
    }

    $stmt->bind_param(
        "issssssssssdssissss",
        $data['employee_id'],
        $data['employee_name'],
        $data['department'],
        $hmo_provider,
        $data['provider_plan'],
        $data['coverage_type'],
        $data['current_contract_no'],
        $data['current_start_date'],
        $data['current_end_date'],
        $data['renewal_contract_no'],
        $data['renewal_start_date'],
        $data['renewal_end_date'],
        $data['premium_amount'],
        $renewal_status,
        $renewal_priority,
        $days_until_expiry,
        $data['renewal_notes'],
        $data['provider_contact'],
        $data['provider_phone']
    );

    if ($stmt->execute()) {
        $_SESSION['success_message'] = "Renewal record added successfully!";
    } else {
        $_SESSION['error_message'] = "Error adding renewal record: " . $stmt->error;
    }
    $stmt->close();
}

// Function to update renewal status
function updateRenewalStatus($conn, $data)
{
    // Handle custom provider in update
    $hmo_provider = $data['hmo_provider'];
    if ($hmo_provider === 'Other' && !empty($data['custom_hmo_provider'])) {
        $hmo_provider = $data['custom_hmo_provider'];
    }

    $sql = "UPDATE hmo_renewals SET 
            renewal_status = ?, 
            hmo_provider = ?,
            provider_plan = ?,
            renewal_contract_no = ?,
            renewal_start_date = ?,
            renewal_end_date = ?,
            premium_amount = ?,
            provider_contact = ?,
            provider_phone = ?,
            renewal_notes = CONCAT(IFNULL(renewal_notes, ''), ?),
            updated_at = CURRENT_TIMESTAMP
            WHERE id = ?";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $_SESSION['error_message'] = "Error preparing statement: " . $conn->error;
        return;
    }

    $note = "\nStatus updated to " . $data['renewal_status'] . " on " . date('Y-m-d');
    if (!empty($data['renewal_notes'])) {
        $note .= "\n" . $data['renewal_notes'];
    }

    $stmt->bind_param(
        "sssssdssssi",
        $data['renewal_status'],
        $hmo_provider,
        $data['provider_plan'],
        $data['renewal_contract_no'],
        $data['renewal_start_date'],
        $data['renewal_end_date'],
        $data['premium_amount'],
        $data['provider_contact'],
        $data['provider_phone'],
        $note,
        $data['renewal_id']
    );

    if ($stmt->execute()) {
        $_SESSION['success_message'] = "Renewal status updated successfully!";
    } else {
        $_SESSION['error_message'] = "Error updating renewal status: " . $stmt->error;
    }
    $stmt->close();
}

// Function to send renewal reminder
function sendRenewalReminder($conn, $data)
{
    $sql = "UPDATE hmo_renewals SET 
            last_reminder_sent = CURDATE(),
            next_reminder_date = DATE_ADD(CURDATE(), INTERVAL 7 DAY),
            renewal_notes = CONCAT(IFNULL(renewal_notes, ''), ?)
            WHERE id = ?";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $_SESSION['error_message'] = "Error preparing statement: " . $conn->error;
        return;
    }

    $note = "\nReminder sent on " . date('Y-m-d') . " - " . $data['reminder_message'];
    $stmt->bind_param("si", $note, $data['renewal_id']);

    if ($stmt->execute()) {
        $_SESSION['success_message'] = "Renewal reminder sent successfully!";
    } else {
        $_SESSION['error_message'] = "Error sending renewal reminder: " . $stmt->error;
    }
    $stmt->close();
}

// Function for bulk renew contracts
function bulkRenewContracts($conn, $data)
{
    if (!isset($data['renewal_ids']) || empty($data['renewal_ids'])) {
        $_SESSION['error_message'] = "No contracts selected for renewal!";
        return;
    }

    $renewal_ids = implode(',', array_map('intval', $data['renewal_ids']));

    $sql = "UPDATE hmo_renewals SET 
            renewal_status = 'Renewed',
            renewal_contract_no = CONCAT('RENEW-', current_contract_no),
            renewal_start_date = current_end_date,
            renewal_end_date = DATE_ADD(current_end_date, INTERVAL 1 YEAR),
            renewal_notes = CONCAT(IFNULL(renewal_notes, ''), ?),
            updated_at = CURRENT_TIMESTAMP
            WHERE id IN ($renewal_ids)";

    $note = "\nBulk renewed on " . date('Y-m-d');
    if ($conn->query($sql)) {
        $_SESSION['success_message'] = count($data['renewal_ids']) . " contracts renewed successfully!";
    } else {
        $_SESSION['error_message'] = "Error renewing contracts: " . $conn->error;
    }
}

// Get employees for dropdown
$employees_query = "SELECT id, department, $name_select FROM employees WHERE status = 'Active' ORDER BY employee_name";
$employees = $conn->query($employees_query);

if (!$employees) {
    // Fallback if the query fails
    $employees = $conn->query("SELECT id, 'General' as department, CONCAT('Employee ', id) as employee_name FROM employees WHERE status = 'Active' ORDER BY id");
}

// Get HMO enrollment statistics
$enrollment_stats_query = $conn->query("
    SELECT 
        COUNT(*) as total_enrollments,
        COUNT(DISTINCT hmo_provider) as total_providers,
        COUNT(CASE WHEN enrollment_status = 'Active' THEN 1 END) as active_enrollments,
        COUNT(CASE WHEN expiration_date < CURDATE() THEN 1 END) as expired_enrollments,
        COUNT(CASE WHEN expiration_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 1 END) as expiring_soon,
        AVG(monthly_premium) as avg_premium
    FROM hmo_enrollments
");

if ($enrollment_stats_query && $enrollment_stats_query->num_rows > 0) {
    $enrollment_stats = $enrollment_stats_query->fetch_assoc();
} else {
    $enrollment_stats = [
        'total_enrollments' => 0,
        'total_providers' => 0,
        'active_enrollments' => 0,
        'expired_enrollments' => 0,
        'expiring_soon' => 0,
        'avg_premium' => 0
    ];
}

// Get provider breakdown from actual enrollments
$provider_enrollment_stats = $conn->query("
    SELECT 
        hmo_provider,
        COUNT(*) as enrollment_count,
        COUNT(CASE WHEN enrollment_status = 'Active' THEN 1 END) as active_count,
        COUNT(CASE WHEN expiration_date < CURDATE() THEN 1 END) as expired_count,
        AVG(monthly_premium) as avg_premium
    FROM hmo_enrollments 
    GROUP BY hmo_provider
    ORDER BY enrollment_count DESC
");

// Get expiring enrollments
$expiring_enrollments = $conn->query("
    SELECT * FROM hmo_enrollments 
    WHERE expiration_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
    AND enrollment_status = 'Active'
    ORDER BY expiration_date ASC
");

// Get expired enrollments
$expired_enrollments = $conn->query("
    SELECT * FROM hmo_enrollments 
    WHERE expiration_date < CURDATE()
    AND enrollment_status = 'Active'
    ORDER BY expiration_date ASC
");

// Get all HMO enrollments
$all_enrollments = $conn->query("SELECT * FROM hmo_enrollments ORDER BY expiration_date ASC");

// Check if providers table exists and get providers
$providers_exists = $conn->query("SHOW TABLES LIKE 'hmo_providers'")->num_rows > 0;
if ($providers_exists) {
    $hmo_providers_list = $conn->query("SELECT * FROM hmo_providers WHERE status = 'Active' ORDER BY provider_name");
} else {
    $hmo_providers_list = false;
}

// Check if renewals table exists and get data
$renewals_exists = $conn->query("SHOW TABLES LIKE 'hmo_renewals'")->num_rows > 0;

if ($renewals_exists) {
    // Get all renewals
    $renewals = $conn->query("SELECT * FROM hmo_renewals ORDER BY days_until_expiry ASC, renewal_priority DESC");

    // Get expiring soon (within 30 days)
    $expiring_soon = $conn->query("SELECT * FROM hmo_renewals WHERE days_until_expiry BETWEEN 0 AND 30 AND renewal_status != 'Renewed' ORDER BY days_until_expiry ASC");

    // Get expired contracts
    $expired_contracts = $conn->query("SELECT * FROM hmo_renewals WHERE days_until_expiry < 0 AND renewal_status != 'Renewed' ORDER BY days_until_expiry ASC");

    // Get contracts needing reminders
    $need_reminders = $conn->query("SELECT * FROM hmo_renewals WHERE (next_reminder_date IS NULL OR next_reminder_date <= CURDATE()) AND renewal_status IN ('Active', 'Pending Renewal') AND days_until_expiry > 0 ORDER BY days_until_expiry ASC");
} else {
    $renewals = $expiring_soon = $expired_contracts = $need_reminders = false;
}

// Get statistics for renewals
if ($renewals_exists) {
    $renewal_stats = $conn->query("
        SELECT 
            COUNT(*) as total_contracts,
            COUNT(CASE WHEN renewal_status = 'Active' THEN 1 END) as active_contracts,
            COUNT(CASE WHEN renewal_status = 'Pending Renewal' THEN 1 END) as pending_renewal,
            COUNT(CASE WHEN renewal_status = 'Renewed' THEN 1 END) as renewed_contracts,
            COUNT(CASE WHEN renewal_status = 'Expired' THEN 1 END) as expired_contracts,
            COUNT(CASE WHEN days_until_expiry BETWEEN 0 AND 30 THEN 1 END) as expiring_30_days,
            COUNT(CASE WHEN days_until_expiry < 0 THEN 1 END) as already_expired,
            AVG(premium_amount) as avg_premium,
            COUNT(DISTINCT hmo_provider) as total_providers
        FROM hmo_renewals
    ")->fetch_assoc();

    // Priority breakdown
    $priority_stats = $conn->query("
        SELECT 
            renewal_priority,
            COUNT(*) as count,
            COUNT(CASE WHEN days_until_expiry < 0 THEN 1 END) as expired_count
        FROM hmo_renewals 
        WHERE renewal_status != 'Renewed'
        GROUP BY renewal_priority
        ORDER BY 
            CASE renewal_priority 
                WHEN 'Critical' THEN 1
                WHEN 'High' THEN 2
                WHEN 'Medium' THEN 3
                WHEN 'Low' THEN 4
            END
    ");

    // Provider statistics for renewals
    $provider_stats = $conn->query("
        SELECT 
            hmo_provider,
            COUNT(*) as contract_count,
            COUNT(CASE WHEN renewal_status = 'Expired' THEN 1 END) as expired_count,
            COUNT(CASE WHEN days_until_expiry BETWEEN 0 AND 30 THEN 1 END) as expiring_count,
            AVG(premium_amount) as avg_premium
        FROM hmo_renewals 
        GROUP BY hmo_provider
        ORDER BY contract_count DESC
        LIMIT 10
    ");
} else {
    $renewal_stats = [
        'total_contracts' => 0,
        'active_contracts' => 0,
        'pending_renewal' => 0,
        'renewed_contracts' => 0,
        'expired_contracts' => 0,
        'expiring_30_days' => 0,
        'already_expired' => 0,
        'avg_premium' => 0,
        'total_providers' => 0
    ];
    $priority_stats = false;
    $provider_stats = false;
}

// Don't close connection yet - we need it for the providers list display
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HMO Renewal Tracking | HR System</title>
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

        /* Provider Styles */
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

        .provider-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .provider-card {
            background: white;
            border-radius: var(--border-radius);
            padding: 1rem;
            border-left: 4px solid var(--primary-color);
            box-shadow: var(--shadow);
        }

        body.dark-mode .provider-card {
            background: var(--dark-card);
        }

        .provider-name {
            font-weight: 600;
            margin-bottom: 0.5rem;
            color: var(--primary-color);
        }

        .provider-details {
            font-size: 0.9rem;
            color: #6c757d;
        }

        body.dark-mode .provider-details {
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

        /* Alert Sections */
        .alert-section {
            padding: 0 1.5rem 1.5rem;
        }

        .alert-container {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            overflow: hidden;
            margin-bottom: 1.5rem;
        }

        body.dark-mode .alert-container {
            background: var(--dark-card);
        }

        .alert-header {
            padding: 1.5rem;
            border-bottom: 1px solid #e3e6f0;
            background: #f8f9fc;
            display: flex;
            justify-content: between;
            align-items: center;
        }

        body.dark-mode .alert-header {
            background: #2d3748;
            border-bottom-color: #4a5568;
        }

        .alert-title {
            font-size: 1.2rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .alert-critical {
            border-left: 4px solid var(--danger-color);
        }

        .alert-warning {
            border-left: 4px solid var(--warning-color);
        }

        .alert-info {
            border-left: 4px solid var(--info-color);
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
            display: flex;
            justify-content: space-between;
            align-items: center;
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
        .status-renewed {
            background: #d1f2eb;
            color: #1cc88a;
        }

        .status-pending {
            background: #fef5e7;
            color: #f6c23e;
        }

        .status-expired,
        .status-critical {
            background: #fde8e8;
            color: #e74a3b;
        }

        .status-under-review {
            background: #e8f4fd;
            color: #36b9cc;
        }

        .status-cancelled {
            background: #fde8e8;
            color: #e74a3b;
        }

        .priority-badge {
            padding: 0.25rem 0.5rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .priority-critical {
            background: #fde8e8;
            color: #e74a3b;
            border: 1px solid #e74a3b;
        }

        .priority-high {
            background: #fef5e7;
            color: #f6c23e;
            border: 1px solid #f6c23e;
        }

        .priority-medium {
            background: #e8f4fd;
            color: #36b9cc;
            border: 1px solid #36b9cc;
        }

        .priority-low {
            background: #e8f6f3;
            color: #20c9a6;
            border: 1px solid #20c9a6;
        }

        .expiry-badge {
            padding: 0.25rem 0.5rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .expiry-critical {
            background: #fde8e8;
            color: #e74a3b;
        }

        .expiry-warning {
            background: #fef5e7;
            color: #f6c23e;
        }

        .expiry-safe {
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

        /* Bulk Actions */
        .bulk-actions {
            padding: 1rem 1.5rem;
            background: #f8f9fc;
            border-bottom: 1px solid #e3e6f0;
            display: flex;
            gap: 0.5rem;
            align-items: center;
        }

        body.dark-mode .bulk-actions {
            background: #2d3748;
            border-bottom-color: #4a5568;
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

            .bulk-actions {
                flex-direction: column;
                align-items: stretch;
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

    <!-- Theme Toggle -->
    <div class="theme-toggle-container">
        <a href="?toggle_theme=true" class="theme-toggle-btn">
            <i class="fas fa-<?php echo $currentTheme === 'dark' ? 'sun' : 'moon'; ?>"></i>
            <?php echo $currentTheme === 'dark' ? 'Light Mode' : 'Dark Mode'; ?>
        </a>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="content-area">
            <!-- Page Header -->
            <div class="page-header">
                <h1 class="page-title">
                    <i class="fas fa-clock"></i>
                    HMO Renewal Tracking
                </h1>
                <p class="page-subtitle">Monitor contract expirations and manage renewals with automated alerts</p>
            </div>

            <!-- Navigation -->
            <div class="nav-container">
                <nav class="nav-breadcrumb">
                    <a href="../hr-dashboard/index.php" class="nav-link">
                        <i class="fas fa-home"></i>
                        Dashboard
                    </a>
                    <i class="fas fa-chevron-right"></i>
                    <span>HMO Renewal Tracking</span>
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

            <!-- Statistics Cards - Updated to show actual enrollment data -->
            <div class="stats-container">
                <div class="stat-card">
                    <div class="stat-value"><?php echo $enrollment_stats['total_enrollments']; ?></div>
                    <div class="stat-label">Total Enrollments</div>
                    <i class="fas fa-file-contract" style="float: right; color: #4e73df; font-size: 1.5rem;"></i>
                </div>
                <div class="stat-card success">
                    <div class="stat-value"><?php echo $enrollment_stats['active_enrollments']; ?></div>
                    <div class="stat-label">Active Enrollments</div>
                    <i class="fas fa-check-circle" style="float: right; color: #1cc88a; font-size: 1.5rem;"></i>
                </div>
                <div class="stat-card warning">
                    <div class="stat-value"><?php echo $enrollment_stats['expiring_soon']; ?></div>
                    <div class="stat-label">Expiring in 30 Days</div>
                    <i class="fas fa-exclamation-triangle" style="float: right; color: #f6c23e; font-size: 1.5rem;"></i>
                </div>
                <div class="stat-card danger">
                    <div class="stat-value"><?php echo $enrollment_stats['expired_enrollments']; ?></div>
                    <div class="stat-label">Already Expired</div>
                    <i class="fas fa-times-circle" style="float: right; color: #e74a3b; font-size: 1.5rem;"></i>
                </div>
            </div>

            <!-- Provider Statistics - Updated to show actual provider data -->
            <div class="stats-container">
                <div class="stat-card teal">
                    <div class="stat-value"><?php echo $enrollment_stats['total_providers']; ?></div>
                    <div class="stat-label">HMO Providers</div>
                    <i class="fas fa-hospital" style="float: right; color: #20c9a6; font-size: 1.5rem;"></i>
                </div>
                <div class="stat-card purple">
                    <div class="stat-value">₱<?php echo number_format($enrollment_stats['avg_premium'], 2); ?></div>
                    <div class="stat-label">Average Premium</div>
                    <i class="fas fa-money-bill-wave" style="float: right; color: #6f42c1; font-size: 1.5rem;"></i>
                </div>
                <div class="stat-card orange">
                    <div class="stat-value"><?php echo $enrollment_stats['active_enrollments']; ?></div>
                    <div class="stat-label">Active Coverage</div>
                    <i class="fas fa-shield-alt" style="float: right; color: #fd7e14; font-size: 1.5rem;"></i>
                </div>
                <div class="stat-card info">
                    <div class="stat-value"><?php echo $enrollment_stats['expiring_soon']; ?></div>
                    <div class="stat-label">Need Renewal</div>
                    <i class="fas fa-clock" style="float: right; color: #36b9cc; font-size: 1.5rem;"></i>
                </div>
            </div>

            <!-- Provider Performance - Updated to show actual enrollment data -->
            <?php if ($provider_enrollment_stats && $provider_enrollment_stats->num_rows > 0): ?>
                <div class="alert-section">
                    <div class="alert-container alert-info">
                        <div class="alert-header">
                            <h3 class="alert-title">
                                <i class="fas fa-chart-bar"></i>
                                Provider Performance Overview (Based on Actual Enrollments)
                            </h3>
                        </div>
                        <div class="provider-stats">
                            <?php while ($provider = $provider_enrollment_stats->fetch_assoc()): ?>
                                <div class="provider-card">
                                    <div class="provider-name"><?php echo htmlspecialchars($provider['hmo_provider']); ?></div>
                                    <div class="provider-details">
                                        <div>Enrollments: <?php echo $provider['enrollment_count']; ?></div>
                                        <div>Active: <?php echo $provider['active_count']; ?></div>
                                        <div>Expired: <?php echo $provider['expired_count']; ?></div>
                                        <div>Avg Premium: ₱<?php echo number_format($provider['avg_premium'], 2); ?></div>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Critical Alerts Section - Updated to show actual enrollment data -->
            <div class="alert-section">
                <!-- Expired Enrollments Alert -->
                <?php if ($expired_enrollments && $expired_enrollments->num_rows > 0): ?>
                    <div class="alert-container alert-critical">
                        <div class="alert-header">
                            <h3 class="alert-title">
                                <i class="fas fa-exclamation-triangle"></i>
                                Expired HMO Enrollments - Immediate Action Required
                            </h3>
                            <span class="badge" style="background: #e74a3b; color: white; padding: 0.25rem 0.5rem; border-radius: 20px;">
                                <?php echo $expired_enrollments->num_rows; ?> Enrollments
                            </span>
                        </div>
                        <table>
                            <thead>
                                <tr>
                                    <th>Employee</th>
                                    <th>Department</th>
                                    <th>Provider</th>
                                    <th>Plan</th>
                                    <th>Expiration Date</th>
                                    <th>Days Expired</th>
                                    <th>Premium</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($enrollment = $expired_enrollments->fetch_assoc()):
                                    $expiry_date = new DateTime($enrollment['expiration_date']);
                                    $today = new DateTime();
                                    $days_expired = $today->diff($expiry_date)->days;
                                ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($enrollment['employee_name']); ?></td>
                                        <td><?php echo htmlspecialchars($enrollment['department']); ?></td>
                                        <td><?php echo htmlspecialchars($enrollment['hmo_provider']); ?></td>
                                        <td><?php echo htmlspecialchars($enrollment['provider_plan'] ?? 'N/A'); ?></td>
                                        <td><?php echo $enrollment['expiration_date']; ?></td>
                                        <td>
                                            <span class="expiry-badge expiry-critical">
                                                <?php echo $days_expired; ?> days
                                            </span>
                                        </td>
                                        <td>₱<?php echo number_format($enrollment['monthly_premium'], 2); ?></td>
                                        <td>
                                            <div class="action-buttons">
                                                <button type="button" class="btn btn-success btn-sm" onclick="renewEnrollment(<?php echo $enrollment['id']; ?>)">
                                                    <i class="fas fa-sync-alt"></i>
                                                    Renew
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <!-- Expiring Soon Alert -->
                <?php if ($expiring_enrollments && $expiring_enrollments->num_rows > 0): ?>
                    <div class="alert-container alert-warning">
                        <div class="alert-header">
                            <h3 class="alert-title">
                                <i class="fas fa-clock"></i>
                                Enrollments Expiring Soon (Within 30 Days)
                            </h3>
                            <span class="badge" style="background: #f6c23e; color: #212529; padding: 0.25rem 0.5rem; border-radius: 20px;">
                                <?php echo $expiring_enrollments->num_rows; ?> Enrollments
                            </span>
                        </div>
                        <table>
                            <thead>
                                <tr>
                                    <th>Employee</th>
                                    <th>Department</th>
                                    <th>Provider</th>
                                    <th>Plan</th>
                                    <th>Expiration Date</th>
                                    <th>Days Left</th>
                                    <th>Premium</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($enrollment = $expiring_enrollments->fetch_assoc()):
                                    $expiry_date = new DateTime($enrollment['expiration_date']);
                                    $today = new DateTime();
                                    $days_left = $expiry_date->diff($today)->days;
                                ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($enrollment['employee_name']); ?></td>
                                        <td><?php echo htmlspecialchars($enrollment['department']); ?></td>
                                        <td><?php echo htmlspecialchars($enrollment['hmo_provider']); ?></td>
                                        <td><?php echo htmlspecialchars($enrollment['provider_plan'] ?? 'N/A'); ?></td>
                                        <td><?php echo $enrollment['expiration_date']; ?></td>
                                        <td>
                                            <span class="expiry-badge expiry-warning">
                                                <?php echo $days_left; ?> days
                                            </span>
                                        </td>
                                        <td>₱<?php echo number_format($enrollment['monthly_premium'], 2); ?></td>
                                        <td>
                                            <div class="action-buttons">
                                                <button type="button" class="btn btn-success btn-sm" onclick="renewEnrollment(<?php echo $enrollment['id']; ?>)">
                                                    <i class="fas fa-sync-alt"></i>
                                                    Renew
                                                </button>
                                                <button type="button" class="btn btn-warning btn-sm" onclick="sendReminder(<?php echo $enrollment['id']; ?>)">
                                                    <i class="fas fa-bell"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Tabs -->
            <div class="tabs-container">
                <div class="tabs">
                    <button class="tab active" onclick="openTab('enrollments-tab')">
                        <i class="fas fa-list"></i>
                        Current Enrollments
                    </button>
                    <button class="tab" onclick="openTab('add-enrollment-tab')">
                        <i class="fas fa-plus-circle"></i>
                        Add Enrollment
                    </button>
                    <button class="tab" onclick="openTab('all-contracts-tab')">
                        <i class="fas fa-file-contract"></i>
                        Renewal Tracking
                    </button>
                    <button class="tab" onclick="openTab('providers-tab')">
                        <i class="fas fa-hospital"></i>
                        Provider Management
                    </button>
                    <button class="tab" onclick="openTab('reminders-tab')">
                        <i class="fas fa-bell"></i>
                        Reminder Management
                    </button>
                </div>

                <!-- Current Enrollments Tab -->
                <div id="enrollments-tab" class="tab-content active">
                    <div class="table-container">
                        <div class="table-header">
                            <h2 class="table-title">
                                <i class="fas fa-id-card"></i>
                                Current HMO Enrollments
                            </h2>
                        </div>
                        <?php if ($all_enrollments && $all_enrollments->num_rows > 0): ?>
                            <table>
                                <thead>
                                    <tr>
                                        <th>Employee</th>
                                        <th>Department</th>
                                        <th>Provider</th>
                                        <th>Plan</th>
                                        <th>Coverage</th>
                                        <th>Effective Date</th>
                                        <th>Expiration Date</th>
                                        <th>Days Left</th>
                                        <th>Premium</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($enrollment = $all_enrollments->fetch_assoc()):
                                        $expiry_date = new DateTime($enrollment['expiration_date']);
                                        $today = new DateTime();
                                        $days_left = $expiry_date->diff($today)->days;
                                        $is_expired = $expiry_date < $today;
                                    ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($enrollment['employee_name']); ?></td>
                                            <td><?php echo htmlspecialchars($enrollment['department']); ?></td>
                                            <td><?php echo htmlspecialchars($enrollment['hmo_provider']); ?></td>
                                            <td><?php echo htmlspecialchars($enrollment['provider_plan'] ?? 'N/A'); ?></td>
                                            <td><?php echo htmlspecialchars($enrollment['coverage_type']); ?></td>
                                            <td><?php echo $enrollment['effective_date']; ?></td>
                                            <td><?php echo $enrollment['expiration_date']; ?></td>
                                            <td>
                                                <?php if ($is_expired): ?>
                                                    <span class="expiry-badge expiry-critical">
                                                        Expired <?php echo $days_left; ?>d
                                                    </span>
                                                <?php elseif ($days_left <= 30): ?>
                                                    <span class="expiry-badge expiry-warning">
                                                        <?php echo $days_left; ?>d
                                                    </span>
                                                <?php else: ?>
                                                    <span class="expiry-badge expiry-safe">
                                                        <?php echo $days_left; ?>d
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td>₱<?php echo number_format($enrollment['monthly_premium'], 2); ?></td>
                                            <td>
                                                <span class="status-badge status-<?php echo strtolower($enrollment['enrollment_status']); ?>">
                                                    <?php echo $enrollment['enrollment_status']; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="action-buttons">
                                                    <button type="button" class="btn btn-success btn-sm" onclick="renewEnrollment(<?php echo $enrollment['id']; ?>)">
                                                        <i class="fas fa-sync-alt"></i>
                                                    </button>
                                                    <button type="button" class="btn btn-info btn-sm" onclick="editEnrollment(<?php echo $enrollment['id']; ?>)">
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
                                <i class="fas fa-id-card"></i>
                                <h3>No HMO Enrollments Yet</h3>
                                <p>Add your first HMO enrollment using the form above.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Add Enrollment Tab -->
                <div id="add-enrollment-tab" class="tab-content">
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
                                    <select name="employee_id" class="form-select" required onchange="fillEmployeeInfo(this, 'enrollment')">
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
                                    <label class="form-label">HMO Provider</label>
                                    <select name="hmo_provider" class="form-select" required onchange="toggleCustomProvider(this, 'hmo-enrollment')">
                                        <?php foreach ($hmo_providers as $key => $value): ?>
                                            <option value="<?php echo $key; ?>"><?php echo $value; ?></option>
                                        <?php endforeach; ?>
                                        <?php if ($hmo_providers_list): ?>
                                            <?php while ($provider = $hmo_providers_list->fetch_assoc()): ?>
                                                <option value="<?php echo htmlspecialchars($provider['provider_name']); ?>">
                                                    <?php echo htmlspecialchars($provider['provider_name']); ?>
                                                </option>
                                            <?php endwhile; ?>
                                        <?php endif; ?>
                                    </select>
                                </div>
                                <div class="form-group" id="custom-hmo-provider-enrollment" style="display: none;">
                                    <label class="form-label">Custom Provider Name</label>
                                    <input type="text" name="custom_hmo_provider" class="form-input" placeholder="Enter custom provider name">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Provider Plan</label>
                                    <input type="text" name="provider_plan" class="form-input" placeholder="e.g., Platinum, Gold, Silver" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Coverage Type</label>
                                    <select name="coverage_type" class="form-select" required>
                                        <option value="Individual">Individual</option>
                                        <option value="Family">Family</option>
                                    </select>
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
                                    <input type="date" name="expiration_date" class="form-input" required>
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
                </div>

                <!-- All Contracts Tab -->
                <div id="all-contracts-tab" class="tab-content">
                    <!-- All Contracts Table -->
                    <div class="table-container">
                        <div class="table-header">
                            <h2 class="table-title">
                                <i class="fas fa-file-contract"></i>
                                All HMO Contracts
                            </h2>
                            <div class="action-buttons">
                                <button class="btn btn-primary btn-sm" onclick="exportRenewals()">
                                    <i class="fas fa-download"></i>
                                    Export
                                </button>
                            </div>
                        </div>
                        <?php if ($renewals_exists && $renewals && $renewals->num_rows > 0): ?>
                            <table>
                                <thead>
                                    <tr>
                                        <th>Employee</th>
                                        <th>Department</th>
                                        <th>Provider</th>
                                        <th>Plan</th>
                                        <th>Coverage</th>
                                        <th>Current End Date</th>
                                        <th>Days Left</th>
                                        <th>Premium</th>
                                        <th>Status</th>
                                        <th>Priority</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $renewals->data_seek(0);
                                    while ($contract = $renewals->fetch_assoc()): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($contract['employee_name']); ?></td>
                                            <td><?php echo htmlspecialchars($contract['department']); ?></td>
                                            <td><?php echo htmlspecialchars($contract['hmo_provider']); ?></td>
                                            <td><?php echo htmlspecialchars($contract['provider_plan'] ?? 'N/A'); ?></td>
                                            <td><?php echo htmlspecialchars($contract['coverage_type']); ?></td>
                                            <td><?php echo $contract['current_end_date']; ?></td>
                                            <td>
                                                <?php if ($contract['days_until_expiry'] < 0): ?>
                                                    <span class="expiry-badge expiry-critical">
                                                        Expired <?php echo abs($contract['days_until_expiry']); ?>d
                                                    </span>
                                                <?php elseif ($contract['days_until_expiry'] <= 30): ?>
                                                    <span class="expiry-badge expiry-warning">
                                                        <?php echo $contract['days_until_expiry']; ?>d
                                                    </span>
                                                <?php else: ?>
                                                    <span class="expiry-badge expiry-safe">
                                                        <?php echo $contract['days_until_expiry']; ?>d
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td>₱<?php echo number_format($contract['premium_amount'], 2); ?></td>
                                            <td>
                                                <span class="status-badge status-<?php echo strtolower($contract['renewal_status']); ?>">
                                                    <?php echo $contract['renewal_status']; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="priority-badge priority-<?php echo strtolower($contract['renewal_priority']); ?>">
                                                    <?php echo $contract['renewal_priority']; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="action-buttons">
                                                    <button type="button" class="btn btn-info btn-sm" onclick="renewContract(<?php echo $contract['id']; ?>)">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <button type="button" class="btn btn-warning btn-sm" onclick="sendReminder(<?php echo $contract['id']; ?>)">
                                                        <i class="fas fa-bell"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-file-contract"></i>
                                <h3>No Contract Records Yet</h3>
                                <p>Add your first renewal record using the form above.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Providers Management Tab -->
                <div id="providers-tab" class="tab-content">
                    <!-- Add Provider Form -->
                    <div class="form-container">
                        <div class="form-header">
                            <h2 class="form-title">
                                <i class="fas fa-plus-circle"></i>
                                Add New HMO Provider
                            </h2>
                        </div>
                        <form method="POST" action="">
                            <div class="form-grid">
                                <div class="form-group">
                                    <label class="form-label">Provider Name</label>
                                    <input type="text" name="provider_name" class="form-input" required>
                                </div>
                            </div>
                            <div class="form-actions">
                                <button type="submit" name="add_provider" class="btn btn-primary">
                                    <i class="fas fa-save"></i>
                                    Add Provider
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- Providers List -->
                    <?php if ($providers_exists): ?>
                        <div class="table-container">
                            <div class="table-header">
                                <h2 class="table-title">
                                    <i class="fas fa-list"></i>
                                    HMO Providers
                                </h2>
                            </div>
                            <?php
                            // Re-query providers for display
                            $providers_list_display = $conn->query("SELECT * FROM hmo_providers ORDER BY provider_name");
                            if ($providers_list_display && $providers_list_display->num_rows > 0): ?>
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Provider Name</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while ($provider = $providers_list_display->fetch_assoc()): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($provider['provider_name']); ?></td>
                                                <td>
                                                    <span class="status-badge status-<?php echo strtolower($provider['status']); ?>">
                                                        <?php echo $provider['status']; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="action-buttons">
                                                        <button type="button" class="btn btn-info btn-sm" onclick="editProvider(<?php echo $provider['id']; ?>)">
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
                                    <i class="fas fa-hospital"></i>
                                    <h3>No HMO Providers Yet</h3>
                                    <p>Add your first HMO provider using the form above.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Reminders Tab -->
                <div id="reminders-tab" class="tab-content">
                    <!-- Reminders Needed -->
                    <div class="table-container">
                        <div class="table-header">
                            <h2 class="table-title">
                                <i class="fas fa-bell"></i>
                                Contracts Needing Reminders
                            </h2>
                        </div>
                        <?php if ($need_reminders && $need_reminders->num_rows > 0): ?>
                            <table>
                                <thead>
                                    <tr>
                                        <th>Employee</th>
                                        <th>Department</th>
                                        <th>Provider</th>
                                        <th>Plan</th>
                                        <th>End Date</th>
                                        <th>Days Left</th>
                                        <th>Last Reminder</th>
                                        <th>Next Reminder</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($contract = $need_reminders->fetch_assoc()): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($contract['employee_name']); ?></td>
                                            <td><?php echo htmlspecialchars($contract['department']); ?></td>
                                            <td><?php echo htmlspecialchars($contract['hmo_provider']); ?></td>
                                            <td><?php echo htmlspecialchars($contract['provider_plan'] ?? 'N/A'); ?></td>
                                            <td><?php echo $contract['current_end_date']; ?></td>
                                            <td>
                                                <span class="expiry-badge expiry-<?php echo $contract['days_until_expiry'] <= 30 ? 'warning' : 'safe'; ?>">
                                                    <?php echo $contract['days_until_expiry']; ?> days
                                                </span>
                                            </td>
                                            <td><?php echo $contract['last_reminder_sent'] ?: 'Never'; ?></td>
                                            <td><?php echo $contract['next_reminder_date'] ?: 'Now'; ?></td>
                                            <td>
                                                <div class="action-buttons">
                                                    <button type="button" class="btn btn-warning btn-sm" onclick="sendReminder(<?php echo $contract['id']; ?>)">
                                                        <i class="fas fa-bell"></i>
                                                        Send Reminder
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-bell-slash"></i>
                                <h3>No Reminders Needed</h3>
                                <p>All contracts are up-to-date with their reminder schedules.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Renew Contract Modal -->
    <div id="renewContractModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Renew HMO Contract</h3>
                <button class="modal-close" onclick="closeModal('renewContractModal')">&times;</button>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="renewal_id" id="renewal_id">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Renewal Status</label>
                        <select name="renewal_status" class="form-select" required>
                            <option value="Renewed">Renewed</option>
                            <option value="Active">Keep Active</option>
                            <option value="Pending Renewal">Pending Renewal</option>
                            <option value="Under Review">Under Review</option>
                            <option value="Cancelled">Cancelled</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">HMO Provider</label>
                        <select name="hmo_provider" class="form-select" required onchange="toggleCustomProvider(this, 'hmo-modal')">
                            <?php foreach ($hmo_providers as $key => $value): ?>
                                <option value="<?php echo $key; ?>"><?php echo $value; ?></option>
                            <?php endforeach; ?>
                            <?php if ($hmo_providers_list): ?>
                                <?php
                                $hmo_providers_list->data_seek(0);
                                while ($provider = $hmo_providers_list->fetch_assoc()): ?>
                                    <option value="<?php echo htmlspecialchars($provider['provider_name']); ?>">
                                        <?php echo htmlspecialchars($provider['provider_name']); ?>
                                    </option>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="form-group" id="custom-hmo-provider-modal" style="display: none;">
                        <label class="form-label">Custom Provider Name</label>
                        <input type="text" name="custom_hmo_provider" class="form-input" placeholder="Enter custom provider name">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Provider Plan</label>
                        <input type="text" name="provider_plan" class="form-input" placeholder="e.g., Platinum, Gold, Silver">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Renewal Contract No.</label>
                        <input type="text" name="renewal_contract_no" class="form-input" placeholder="Auto-generated if empty">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Renewal Start Date</label>
                        <input type="date" name="renewal_start_date" class="form-input">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Renewal End Date</label>
                        <input type="date" name="renewal_end_date" class="form-input">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Premium Amount (₱)</label>
                        <input type="number" name="premium_amount" class="form-input" step="0.01">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Provider Contact Person</label>
                        <input type="text" name="provider_contact" class="form-input" placeholder="Contact person name">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Provider Phone</label>
                        <input type="text" name="provider_phone" class="form-input" placeholder="Provider contact number">
                    </div>
                    <div class="form-group" style="grid-column: 1 / -1;">
                        <label class="form-label">Renewal Notes</label>
                        <textarea name="renewal_notes" class="form-textarea" placeholder="Additional notes about this renewal..."></textarea>
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" name="update_renewal_status" class="btn btn-primary">Update Contract</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('renewContractModal')">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Send Reminder Modal -->
    <div id="sendReminderModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Send Renewal Reminder</h3>
                <button class="modal-close" onclick="closeModal('sendReminderModal')">&times;</button>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="renewal_id" id="reminder_renewal_id">
                <div class="form-group">
                    <label class="form-label">Reminder Message</label>
                    <textarea name="reminder_message" class="form-textarea" required placeholder="Enter reminder message...">Your HMO contract is expiring soon. Please contact HR for renewal procedures.</textarea>
                </div>
                <div class="form-actions">
                    <button type="submit" name="send_reminder" class="btn btn-warning">Send Reminder</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('sendReminderModal')">Cancel</button>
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

        function fillEmployeeInfo(select, type) {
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

        function renewContract(renewalId) {
            document.getElementById('renewal_id').value = renewalId;

            // Set renewal end date to one year from today by default
            var nextYear = new Date();
            nextYear.setFullYear(nextYear.getFullYear() + 1);
            document.querySelector('input[name="renewal_end_date"]').value = nextYear.toISOString().split('T')[0];

            document.getElementById('renewContractModal').style.display = 'flex';
        }

        function renewEnrollment(enrollmentId) {
            alert('Renew enrollment functionality for ID: ' + enrollmentId);
            // This would open a modal to renew the enrollment
        }

        function editEnrollment(enrollmentId) {
            alert('Edit enrollment functionality for ID: ' + enrollmentId);
            // This would open a modal to edit the enrollment
        }

        function sendReminder(renewalId) {
            document.getElementById('reminder_renewal_id').value = renewalId;
            document.getElementById('sendReminderModal').style.display = 'flex';
        }

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        function toggleSelectAll(type) {
            var checkboxes = document.getElementsByClassName(type + '-checkbox');
            var masterCheckbox = document.getElementById('select-all-' + type);

            for (var i = 0; i < checkboxes.length; i++) {
                checkboxes[i].checked = masterCheckbox.checked;
            }
        }

        function exportRenewals() {
            alert('Export functionality would be implemented here. This would generate an Excel/PDF report of all renewal records.');
            // In a real implementation, this would redirect to an export script
            // window.location.href = 'export-renewals.php?type=all';
        }

        function editProvider(providerId) {
            alert('Edit provider functionality for provider ID: ' + providerId);
            // In a real implementation, this would open a modal with provider details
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

        // Auto-fill renewal dates based on current end date
        document.addEventListener('DOMContentLoaded', function() {
            var currentEndDateInput = document.querySelector('input[name="current_end_date"]');
            if (currentEndDateInput) {
                currentEndDateInput.addEventListener('change', function() {
                    var currentEndDate = new Date(this.value);
                    var renewalStartDate = new Date(currentEndDate);
                    renewalStartDate.setDate(renewalStartDate.getDate() + 1);

                    var renewalEndDate = new Date(currentEndDate);
                    renewalEndDate.setFullYear(renewalEndDate.getFullYear() + 1);

                    document.querySelector('input[name="renewal_start_date"]').value = renewalStartDate.toISOString().split('T')[0];
                    document.querySelector('input[name="renewal_end_date"]').value = renewalEndDate.toISOString().split('T')[0];
                });
            }

            // Set default dates for enrollment form
            var effectiveDateInput = document.querySelector('input[name="effective_date"]');
            var expirationDateInput = document.querySelector('input[name="expiration_date"]');

            if (effectiveDateInput && !effectiveDateInput.value) {
                effectiveDateInput.valueAsDate = new Date();
            }

            if (expirationDateInput && !expirationDateInput.value) {
                var nextYear = new Date();
                nextYear.setFullYear(nextYear.getFullYear() + 1);
                expirationDateInput.valueAsDate = nextYear;
            }

            // Handle form submission for custom providers
            var forms = document.querySelectorAll('form');
            forms.forEach(function(form) {
                form.addEventListener('submit', function(e) {
                    var hmoProviderSelect = form.querySelector('select[name="hmo_provider"]');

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
                });
            });
        });
    </script>
</body>

</html>

<?php
// Close connection at the very end
$conn->close();
?>