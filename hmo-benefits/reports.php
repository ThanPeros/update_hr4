<?php
// hmo-benefits-reports.php - HMO & Benefits Reports
ob_start();
session_start();
include '../includes/sidebar.php';

// Include database configuration and get connection
$conn = include '../config/db.php';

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

// First, let's check the structure of the employees table
try {
    $employee_columns = $conn->query("SHOW COLUMNS FROM employees");
    if (!$employee_columns) {
        throw new Exception("Failed to fetch employee table structure");
    }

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
} catch (Exception $e) {
    error_log("Employee structure error: " . $e->getMessage());
    $name_select = "CONCAT('Employee ', id) as employee_name";
}

// Function to check for expiring HMO contracts
function getExpiringContracts($conn, $days_threshold = 30)
{
    try {
        $future_date = date('Y-m-d', strtotime("+$days_threshold days"));
        $today = date('Y-m-d');

        $sql = "SELECT * FROM hmo_enrollments 
                WHERE expiration_date BETWEEN ? AND ? 
                AND enrollment_status = 'Active'
                AND renewal_reminder_sent = FALSE
                ORDER BY expiration_date ASC";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Failed to prepare expiring contracts query: " . $conn->error);
        }

        $stmt->bind_param("ss", $today, $future_date);
        $stmt->execute();
        $result = $stmt->get_result();
        $expiring_contracts = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $expiring_contracts;
    } catch (Exception $e) {
        error_log("getExpiringContracts error: " . $e->getMessage());
        return [];
    }
}

// Function to get expired contracts
function getExpiredContracts($conn)
{
    try {
        $today = date('Y-m-d');

        $sql = "SELECT * FROM hmo_enrollments 
                WHERE expiration_date < ? 
                AND enrollment_status = 'Active'
                ORDER BY expiration_date ASC";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Failed to prepare expired contracts query: " . $conn->error);
        }

        $stmt->bind_param("s", $today);
        $stmt->execute();
        $result = $stmt->get_result();
        $expired_contracts = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $expired_contracts;
    } catch (Exception $e) {
        error_log("getExpiredContracts error: " . $e->getMessage());
        return [];
    }
}

// Function to generate mock usage data
function generateMockUsageData($conn)
{
    try {
        $usage_data = [
            'monthly_usage' => [
                'Consultations' => rand(50, 200),
                'Laboratory Tests' => rand(20, 80),
                'Dental Procedures' => rand(10, 40),
                'Emergency Cases' => rand(5, 25),
                'Hospital Confinements' => rand(2, 15)
            ],
            'department_usage' => [
                'IT' => rand(5000, 15000),
                'HR' => rand(3000, 8000),
                'Finance' => rand(4000, 12000),
                'Marketing' => rand(2000, 6000),
                'Operations' => rand(6000, 18000),
                'Sales' => rand(3000, 9000)
            ],
            'provider_claims' => [
                'Maxicare' => rand(50000, 150000),
                'Intellicare' => rand(40000, 120000),
                'Medicard' => rand(30000, 90000),
                'Avega' => rand(20000, 60000),
                'PhilCare' => rand(25000, 75000)
            ]
        ];

        return $usage_data;
    } catch (Exception $e) {
        error_log("generateMockUsageData error: " . $e->getMessage());
        return [
            'monthly_usage' => [],
            'department_usage' => [],
            'provider_claims' => []
        ];
    }
}

// Check if HMO table exists before querying it
try {
    $hmo_table_exists = $conn->query("SHOW TABLES LIKE 'hmo_enrollments'")->num_rows > 0;
    if ($hmo_table_exists) {
        // Get renewal alerts
        $expiring_contracts = getExpiringContracts($conn);
        $expired_contracts = getExpiredContracts($conn);
        $total_renewal_alerts = count($expiring_contracts) + count($expired_contracts);

        // Get cost per department
        $dept_cost_query = $conn->query("
            SELECT 
                department,
                COUNT(*) as employee_count,
                SUM(monthly_premium) as total_monthly_cost,
                AVG(monthly_premium) as avg_premium,
                COUNT(CASE WHEN coverage_type = 'Family' THEN 1 END) as family_count
            FROM hmo_enrollments 
            WHERE enrollment_status = 'Active'
            GROUP BY department
            ORDER BY total_monthly_cost DESC
        ");
        $department_costs = $dept_cost_query ?: false;

        // Get HMO members list
        $hmo_members_query = $conn->query("
            SELECT 
                employee_name,
                department,
                hmo_provider,
                coverage_type,
                monthly_premium,
                dependents_count,
                effective_date,
                expiration_date
            FROM hmo_enrollments 
            WHERE enrollment_status = 'Active'
            ORDER BY department, employee_name
        ");
        $hmo_members = $hmo_members_query ?: false;
    } else {
        $expiring_contracts = [];
        $expired_contracts = [];
        $total_renewal_alerts = 0;
        $department_costs = false;
        $hmo_members = false;
    }
} catch (Exception $e) {
    error_log("HMO table check error: " . $e->getMessage());
    $hmo_table_exists = false;
    $expiring_contracts = [];
    $expired_contracts = [];
    $total_renewal_alerts = 0;
    $department_costs = false;
    $hmo_members = false;
}

// Check if benefits table exists before querying it
try {
    $benefits_table_exists = $conn->query("SHOW TABLES LIKE 'employee_benefits'")->num_rows > 0;
} catch (Exception $e) {
    error_log("Benefits table check error: " . $e->getMessage());
    $benefits_table_exists = false;
}

// Generate mock usage data
try {
    $usage_data = generateMockUsageData($conn);
} catch (Exception $e) {
    error_log("Usage data generation error: " . $e->getMessage());
    $usage_data = [
        'monthly_usage' => [],
        'department_usage' => [],
        'provider_claims' => []
    ];
}

// Get statistics
try {
    $total_employees_result = $conn->query("SELECT COUNT(*) as count FROM employees");
    $total_employees = $total_employees_result ? $total_employees_result->fetch_assoc()['count'] : 0;
} catch (Exception $e) {
    error_log("Total employees query error: " . $e->getMessage());
    $total_employees = 0;
}

// Check if HMO table exists for stats
try {
    if ($hmo_table_exists) {
        $hmo_stats_result = $conn->query("
            SELECT 
                COUNT(*) as total_enrollments,
                COUNT(DISTINCT employee_id) as enrolled_employees,
                COUNT(CASE WHEN coverage_type = 'Family' THEN 1 END) as family_coverage,
                COUNT(CASE WHEN coverage_type = 'Individual' THEN 1 END) as individual_coverage,
                COUNT(CASE WHEN enrollment_status = 'Active' THEN 1 END) as active_enrollments,
                COALESCE(AVG(monthly_premium), 0) as avg_premium,
                COALESCE(SUM(monthly_premium), 0) as total_monthly_cost
            FROM hmo_enrollments
        ");
        $hmo_stats = $hmo_stats_result ? $hmo_stats_result->fetch_assoc() : [
            'total_enrollments' => 0,
            'enrolled_employees' => 0,
            'family_coverage' => 0,
            'individual_coverage' => 0,
            'active_enrollments' => 0,
            'avg_premium' => 0,
            'total_monthly_cost' => 0
        ];
    } else {
        $hmo_stats = [
            'total_enrollments' => 0,
            'enrolled_employees' => 0,
            'family_coverage' => 0,
            'individual_coverage' => 0,
            'active_enrollments' => 0,
            'avg_premium' => 0,
            'total_monthly_cost' => 0
        ];
    }
} catch (Exception $e) {
    error_log("HMO stats query error: " . $e->getMessage());
    $hmo_stats = [
        'total_enrollments' => 0,
        'enrolled_employees' => 0,
        'family_coverage' => 0,
        'individual_coverage' => 0,
        'active_enrollments' => 0,
        'avg_premium' => 0,
        'total_monthly_cost' => 0
    ];
}

// Check if benefits table exists for stats
try {
    if ($benefits_table_exists) {
        $benefits_stats_result = $conn->query("
            SELECT 
                COUNT(*) as total_benefits,
                COUNT(DISTINCT employee_id) as employees_with_benefits,
                COUNT(CASE WHEN status = 'Active' THEN 1 END) as active_benefits,
                COALESCE(SUM(coverage_amount), 0) as total_coverage,
                COALESCE(SUM(employer_contribution), 0) as total_employer_cost
            FROM employee_benefits
        ");
        $benefits_stats = $benefits_stats_result ? $benefits_stats_result->fetch_assoc() : [
            'total_benefits' => 0,
            'employees_with_benefits' => 0,
            'active_benefits' => 0,
            'total_coverage' => 0,
            'total_employer_cost' => 0
        ];
    } else {
        $benefits_stats = [
            'total_benefits' => 0,
            'employees_with_benefits' => 0,
            'active_benefits' => 0,
            'total_coverage' => 0,
            'total_employer_cost' => 0
        ];
    }
} catch (Exception $e) {
    error_log("Benefits stats query error: " . $e->getMessage());
    $benefits_stats = [
        'total_benefits' => 0,
        'employees_with_benefits' => 0,
        'active_benefits' => 0,
        'total_coverage' => 0,
        'total_employer_cost' => 0
    ];
}

// Get total dependents
try {
    $total_dependents = 0;
    if ($hmo_table_exists) {
        $dependents_result = $conn->query("SELECT SUM(dependents_count) as total FROM hmo_enrollments WHERE enrollment_status = 'Active'");
        $total_dependents = $dependents_result ? $dependents_result->fetch_assoc()['total'] : 0;
    }
} catch (Exception $e) {
    error_log("Dependents query error: " . $e->getMessage());
    $total_dependents = 0;
}

// Note: We don't close the connection here since it might be used elsewhere
// The connection will be automatically closed when the script ends
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HMO & Benefits Reports | HR System</title>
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

        /* Reports Section */
        .reports-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
            gap: 1.5rem;
            padding: 1.5rem;
        }

        .report-card {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            padding: 1.5rem;
            transition: all 0.3s;
        }

        body.dark-mode .report-card {
            background: var(--dark-card);
        }

        .report-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 0.5rem 2rem 0 rgba(58, 59, 69, 0.2);
        }

        .report-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid #e3e6f0;
        }

        body.dark-mode .report-header {
            border-bottom-color: #4a5568;
        }

        .report-title {
            font-size: 1.2rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .usage-bar {
            background: #e9ecef;
            border-radius: 10px;
            height: 20px;
            margin: 0.5rem 0;
            overflow: hidden;
        }

        body.dark-mode .usage-bar {
            background: #4a5568;
        }

        .usage-fill {
            height: 100%;
            border-radius: 10px;
            transition: width 0.3s ease;
        }

        .usage-fill.primary {
            background: var(--primary-color);
        }

        .usage-fill.success {
            background: var(--success-color);
        }

        .usage-fill.warning {
            background: var(--warning-color);
        }

        .usage-fill.danger {
            background: var(--danger-color);
        }

        .usage-fill.info {
            background: var(--info-color);
        }

        .usage-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 1px solid #e3e6f0;
        }

        body.dark-mode .usage-item {
            border-bottom-color: #4a5568;
        }

        .usage-label {
            font-weight: 600;
            flex: 1;
        }

        .usage-value {
            font-weight: 600;
            color: var(--primary-color);
        }

        body.dark-mode .usage-value {
            color: var(--info-color);
        }

        .chart-container {
            height: 200px;
            display: flex;
            align-items: flex-end;
            gap: 10px;
            margin-top: 1rem;
            padding: 1rem;
            background: #f8f9fc;
            border-radius: var(--border-radius);
        }

        body.dark-mode .chart-container {
            background: #2d3748;
        }

        .chart-bar {
            flex: 1;
            background: var(--primary-color);
            border-radius: 4px 4px 0 0;
            transition: all 0.3s;
            position: relative;
            min-height: 20px;
        }

        .chart-bar:hover {
            opacity: 0.8;
            transform: scaleY(1.05);
        }

        .chart-label {
            position: absolute;
            bottom: -25px;
            left: 0;
            right: 0;
            text-align: center;
            font-size: 0.8rem;
            color: #6c757d;
        }

        body.dark-mode .chart-label {
            color: #a0aec0;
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

        /* Status badges */
        .status-badge {
            padding: 0.25rem 0.5rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            display: inline-block;
        }

        .status-pending {
            background: #fef5e7;
            color: #f6c23e;
        }

        body.dark-mode .status-pending {
            background: #44320a;
            color: #f6c23e;
        }

        /* Table styles */
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1rem;
        }

        th,
        td {
            padding: 0.75rem;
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

        @media(max-width:768px) {
            .main-content {
                padding: 1rem;
            }

            .reports-grid {
                grid-template-columns: 1fr;
            }

            .chart-container {
                height: 150px;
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

            .alert-actions {
                flex-direction: column;
            }

            .report-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
            }
        }
    </style>
</head>

<body class="<?php echo $currentTheme === 'dark' ? 'dark-mode' : ''; ?>">

    <!-- Theme Toggle Button -->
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
                    <i class="fas fa-chart-bar"></i>
                    HMO & Benefits Reports
                </h1>
                <p class="page-subtitle">View comprehensive reports and analytics for HMO and benefits administration</p>
            </div>

            <!-- Navigation -->
            <div class="nav-container">
                <nav class="nav-breadcrumb">
                    <a href="../hr-dashboard/index.php" class="nav-link">
                        <i class="fas fa-home"></i>
                        Dashboard
                    </a>
                    <i class="fas fa-chevron-right"></i>
                    <span>HMO & Benefits Reports</span>
                </nav>
            </div>

            <!-- Renewal Alerts Section -->
            <?php if ($total_renewal_alerts > 0): ?>
                <div class="alerts-container">
                    <div class="report-card">
                        <div class="report-header">
                            <h2 class="report-title">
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
                                        <span class="alert-value"><?php echo htmlspecialchars($contract['expiration_date']); ?></span>
                                    </div>
                                    <div class="alert-info">
                                        <span class="alert-label">Coverage Type</span>
                                        <span class="alert-value"><?php echo htmlspecialchars($contract['coverage_type']); ?></span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <!-- Expiring Contracts -->
                        <?php foreach ($expiring_contracts as $contract):
                            try {
                                $expiration_date = new DateTime($contract['expiration_date']);
                                $today = new DateTime();
                                $days_remaining = $today->diff($expiration_date)->days;
                            } catch (Exception $e) {
                                $days_remaining = 0;
                            }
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
                                        <span class="alert-value"><?php echo htmlspecialchars($contract['expiration_date']); ?></span>
                                    </div>
                                    <div class="alert-info">
                                        <span class="alert-label">Premium</span>
                                        <span class="alert-value">₱<?php echo number_format($contract['monthly_premium'], 2); ?></span>
                                    </div>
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

            <!-- Coverage Breakdown -->
            <div class="stats-container">
                <div class="stat-card teal">
                    <div class="stat-value"><?php echo $hmo_stats['family_coverage']; ?></div>
                    <div class="stat-label">Family Coverage</div>
                    <i class="fas fa-users" style="float: right; color: #20c9a6; font-size: 1.5rem;"></i>
                </div>
                <div class="stat-card orange">
                    <div class="stat-value"><?php echo $hmo_stats['individual_coverage']; ?></div>
                    <div class="stat-label">Individual Coverage</div>
                    <i class="fas fa-user" style="float: right; color: #fd7e14; font-size: 1.5rem;"></i>
                </div>
                <div class="stat-card warning">
                    <div class="stat-value"><?php echo $benefits_stats['total_benefits']; ?></div>
                    <div class="stat-label">Active Benefits</div>
                    <i class="fas fa-clipboard-list" style="float: right; color: #f6c23e; font-size: 1.5rem;"></i>
                </div>
                <div class="stat-card danger">
                    <div class="stat-value">₱<?php echo number_format($hmo_stats['avg_premium'], 2); ?></div>
                    <div class="stat-label">Avg Premium</div>
                    <i class="fas fa-chart-bar" style="float: right; color: #e74a3b; font-size: 1.5rem;"></i>
                </div>
            </div>

            <!-- Reports Section -->
            <div class="reports-grid">
                <!-- HMO Members List -->
                <div class="report-card">
                    <div class="report-header">
                        <h2 class="report-title">
                            <i class="fas fa-users"></i>
                            HMO Members List
                        </h2>
                        <button class="btn btn-primary btn-sm" onclick="generatePDF('hmo-members')">
                            <i class="fas fa-download"></i> Export PDF
                        </button>
                    </div>
                    <?php if ($hmo_members && $hmo_members->num_rows > 0): ?>
                        <div style="max-height: 400px; overflow-y: auto;">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Employee</th>
                                        <th>Department</th>
                                        <th>Provider</th>
                                        <th>Coverage</th>
                                        <th>Premium</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($member = $hmo_members->fetch_assoc()): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($member['employee_name']); ?></td>
                                            <td><?php echo htmlspecialchars($member['department']); ?></td>
                                            <td><?php echo htmlspecialchars($member['hmo_provider']); ?></td>
                                            <td><?php echo htmlspecialchars($member['coverage_type']); ?></td>
                                            <td>₱<?php echo number_format($member['monthly_premium'], 2); ?></td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-users"></i>
                            <h3>No HMO Members</h3>
                            <p>No active HMO enrollments found.</p>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Cost Per Department -->
                <div class="report-card">
                    <div class="report-header">
                        <h2 class="report-title">
                            <i class="fas fa-money-bill-wave"></i>
                            Cost Per Department
                        </h2>
                        <span class="stat-value">₱<?php echo number_format($hmo_stats['total_monthly_cost'], 2); ?></span>
                    </div>
                    <?php if ($department_costs && $department_costs->num_rows > 0): ?>
                        <?php while ($dept = $department_costs->fetch_assoc()):
                            $percentage = ($dept['total_monthly_cost'] / $hmo_stats['total_monthly_cost']) * 100;
                        ?>
                            <div class="usage-item">
                                <div class="usage-label">
                                    <?php echo htmlspecialchars($dept['department']); ?>
                                    <small>(<?php echo $dept['employee_count']; ?> employees)</small>
                                </div>
                                <div class="usage-value">₱<?php echo number_format($dept['total_monthly_cost'], 2); ?></div>
                            </div>
                            <div class="usage-bar">
                                <div class="usage-fill primary" style="width: <?php echo $percentage; ?>%"></div>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-chart-pie"></i>
                            <h3>No Cost Data</h3>
                            <p>No department cost data available.</p>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Usage Summary -->
                <div class="report-card">
                    <div class="report-header">
                        <h2 class="report-title">
                            <i class="fas fa-chart-line"></i>
                            Monthly Usage Summary
                        </h2>
                        <span class="stat-value"><?php echo array_sum($usage_data['monthly_usage']); ?> claims</span>
                    </div>
                    <?php foreach ($usage_data['monthly_usage'] as $service => $count):
                        $max_usage = max($usage_data['monthly_usage']);
                        $percentage = ($count / $max_usage) * 100;
                    ?>
                        <div class="usage-item">
                            <div class="usage-label"><?php echo $service; ?></div>
                            <div class="usage-value"><?php echo $count; ?> claims</div>
                        </div>
                        <div class="usage-bar">
                            <div class="usage-fill success" style="width: <?php echo $percentage; ?>%"></div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Provider Claims Distribution -->
                <div class="report-card">
                    <div class="report-header">
                        <h2 class="report-title">
                            <i class="fas fa-hospital"></i>
                            Provider Claims Distribution
                        </h2>
                        <span class="stat-value">₱<?php echo number_format(array_sum($usage_data['provider_claims']), 2); ?></span>
                    </div>
                    <div class="chart-container">
                        <?php
                        $max_claim = max($usage_data['provider_claims']);
                        foreach ($usage_data['provider_claims'] as $provider => $amount):
                            $height = ($amount / $max_claim) * 100;
                        ?>
                            <div class="chart-bar" style="height: <?php echo $height; ?>%" title="<?php echo $provider; ?>: ₱<?php echo number_format($amount, 2); ?>">
                                <div class="chart-label"><?php echo $provider; ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Department Usage Cost -->
                <div class="report-card">
                    <div class="report-header">
                        <h2 class="report-title">
                            <i class="fas fa-building"></i>
                            Department Usage Cost
                        </h2>
                        <span class="stat-value">₱<?php echo number_format(array_sum($usage_data['department_usage']), 2); ?></span>
                    </div>
                    <div class="chart-container">
                        <?php
                        $max_dept = max($usage_data['department_usage']);
                        $colors = ['primary', 'success', 'warning', 'danger', 'info', 'teal'];
                        $color_index = 0;
                        foreach ($usage_data['department_usage'] as $dept => $cost):
                            $height = ($cost / $max_dept) * 100;
                            $color_class = $colors[$color_index % count($colors)];
                            $color_index++;
                        ?>
                            <div class="chart-bar <?php echo $color_class; ?>" style="height: <?php echo $height; ?>%" title="<?php echo $dept; ?>: ₱<?php echo number_format($cost, 2); ?>">
                                <div class="chart-label"><?php echo $dept; ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Coverage Statistics -->
                <div class="report-card">
                    <div class="report-header">
                        <h2 class="report-title">
                            <i class="fas fa-chart-pie"></i>
                            Coverage Statistics
                        </h2>
                        <span class="stat-value"><?php echo $hmo_stats['enrolled_employees']; ?> enrolled</span>
                    </div>
                    <div class="usage-item">
                        <div class="usage-label">Individual Coverage</div>
                        <div class="usage-value"><?php echo $hmo_stats['individual_coverage']; ?> members</div>
                    </div>
                    <div class="usage-bar">
                        <div class="usage-fill info" style="width: <?php echo ($hmo_stats['individual_coverage'] / $hmo_stats['enrolled_employees']) * 100; ?>%"></div>
                    </div>

                    <div class="usage-item">
                        <div class="usage-label">Family Coverage</div>
                        <div class="usage-value"><?php echo $hmo_stats['family_coverage']; ?> members</div>
                    </div>
                    <div class="usage-bar">
                        <div class="usage-fill warning" style="width: <?php echo ($hmo_stats['family_coverage'] / $hmo_stats['enrolled_employees']) * 100; ?>%"></div>
                    </div>

                    <div class="usage-item">
                        <div class="usage-label">Total Dependents</div>
                        <div class="usage-value">
                            <?php echo $total_dependents; ?> dependents
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        function generatePDF(reportType) {
            alert('PDF generation for ' + reportType + ' would be implemented here');
            // In a real implementation, this would call a server-side script to generate PDF
            // window.location.href = 'generate-pdf.php?report=' + reportType;
        }

        // Animate chart bars on page load
        document.addEventListener('DOMContentLoaded', function() {
            const chartBars = document.querySelectorAll('.chart-bar');
            chartBars.forEach(bar => {
                const height = bar.style.height;
                bar.style.height = '0%';
                setTimeout(() => {
                    bar.style.height = height;
                }, 100);
            });
        });
    </script>
</body>

</html>