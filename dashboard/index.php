<?php
// Start output buffering at the VERY beginning
ob_start();
session_start();
include '../includes/sidebar.php';

// Include database configuration
include '../config/db.php';

// Initialize theme if not set
if (!isset($_SESSION['theme'])) {
    $_SESSION['theme'] = 'light';
}

// Handle theme toggle - do this before any HTML output
if (isset($_GET['toggle_theme'])) {
    $_SESSION['theme'] = ($_SESSION['theme'] === 'light') ? 'dark' : 'light';
    $current_url = strtok($_SERVER["REQUEST_URI"], '?');

    // Clear output buffer before redirect
    ob_end_clean();
    header('Location: ' . $current_url);
    exit;
}

$currentTheme = isset($_SESSION['theme']) ? $_SESSION['theme'] : 'light';

// Check if PDO connection exists
if (!isset($pdo)) {
    die("Database connection not established");
}

// COMPREHENSIVE DATA FETCHING FOR ALL ANALYTICS

// 1. EMPLOYEE DEMOGRAPHICS & DISTRIBUTION
$total_employees = $pdo->query("SELECT COUNT(*) as total FROM employees")->fetch()['total'];
$active_employees = $pdo->query("SELECT COUNT(*) as active FROM employees WHERE status = 'Active'")->fetch()['active'];
$inactive_employees = $pdo->query("SELECT COUNT(*) as inactive FROM employees WHERE status = 'Inactive'")->fetch()['inactive'];

// Department distribution
$dept_distribution = $pdo->query("SELECT department, COUNT(*) as count FROM employees GROUP BY department")->fetchAll();

// Job title distribution
$job_title_distribution = $pdo->query("SELECT job_title, COUNT(*) as count FROM employees GROUP BY job_title")->fetchAll();

// Employment status distribution
$employment_status_distribution = $pdo->query("SELECT employment_status, COUNT(*) as count FROM employees GROUP BY employment_status")->fetchAll();

// Gender distribution
$gender_distribution = $pdo->query("SELECT gender, COUNT(*) as count FROM employees GROUP BY gender")->fetchAll();

// Age distribution
$age_distribution = $pdo->query("
    SELECT 
        CASE 
            WHEN age < 25 THEN 'Under 25'
            WHEN age BETWEEN 25 AND 34 THEN '25-34'
            WHEN age BETWEEN 35 AND 44 THEN '35-44'
            WHEN age BETWEEN 45 AND 54 THEN '45-54'
            ELSE '55+'
        END as age_group,
        COUNT(*) as count
    FROM employees 
    GROUP BY age_group
    ORDER BY 
        CASE age_group
            WHEN 'Under 25' THEN 1
            WHEN '25-34' THEN 2
            WHEN '35-44' THEN 3
            WHEN '45-54' THEN 4
            ELSE 5
        END
")->fetchAll();

// 2. COMPENSATION & SALARY ANALYTICS
// Accurate payroll calculation
$payroll_data = $pdo->query("
    SELECT 
        COALESCE(SUM(
            e.salary + 
            (COALESCE(e.overtime_hours, 0) * (e.salary/160 * 1.25))
        ), 0) as gross_payroll,
        COUNT(*) as employee_count
    FROM employees e
    WHERE e.status = 'Active'
")->fetch();

$total_payroll = $payroll_data['gross_payroll'];
$avg_salary = $pdo->query("SELECT AVG(salary) as avg FROM employees WHERE status = 'Active'")->fetch()['avg'];

// Salary by department
$salary_by_dept = $pdo->query("
    SELECT department, 
           AVG(salary) as avg_salary, 
           MIN(salary) as min_salary,
           MAX(salary) as max_salary,
           COUNT(*) as employee_count
    FROM employees 
    WHERE status = 'Active' 
    GROUP BY department
")->fetchAll();

// Salary distribution
$salary_distribution = $pdo->query("
    SELECT 
        CASE 
            WHEN salary < 20000 THEN 'Below ₱20k'
            WHEN salary BETWEEN 20000 AND 34999 THEN '₱20k - ₱34,999'
            WHEN salary BETWEEN 35000 AND 49999 THEN '₱35k - ₱49,999'
            WHEN salary BETWEEN 50000 AND 74999 THEN '₱50k - ₱74,999'
            ELSE '₱75k and above'
        END as salary_range,
        COUNT(*) as count
    FROM employees 
    WHERE status = 'Active'
    GROUP BY salary_range
    ORDER BY 
        CASE salary_range
            WHEN 'Below ₱20k' THEN 1
            WHEN '₱20k - ₱34,999' THEN 2
            WHEN '₱35k - ₱49,999' THEN 3
            WHEN '₱50k - ₱74,999' THEN 4
            ELSE 5
        END
")->fetchAll();

// 3. BONUS & INCENTIVE TRACKING
$total_bonus_payout = $pdo->query("SELECT COALESCE(SUM(amount), 0) as total FROM bonus_records WHERE status = 'Paid'")->fetch()['total'];
$pending_bonus = $pdo->query("SELECT COALESCE(SUM(amount), 0) as total FROM bonus_records WHERE status = 'Pending'")->fetch()['total'];

$bonus_by_type = $pdo->query("
    SELECT bonus_type, 
           COUNT(*) as count, 
           COALESCE(SUM(amount), 0) as total,
           AVG(amount) as avg_amount
    FROM bonus_records 
    GROUP BY bonus_type
")->fetchAll();

$bonus_status_distribution = $pdo->query("
    SELECT status, 
           COUNT(*) as count,
           COALESCE(SUM(amount), 0) as total_amount
    FROM bonus_records 
    GROUP BY status
")->fetchAll();

// 4. EMPLOYEE MOVEMENT & CAREER PROGRESSION
$promotion_count = $pdo->query("SELECT COUNT(*) as count FROM position_history WHERE change_type = 'Promotion'")->fetch()['count'];
$transfer_count = $pdo->query("SELECT COUNT(*) as count FROM position_history WHERE change_type = 'Transfer'")->fetch()['count'];

$position_changes = $pdo->query("
    SELECT 
        MONTH(change_date) as month,
        COUNT(*) as count
    FROM position_history 
    WHERE YEAR(change_date) = YEAR(CURDATE())
    GROUP BY MONTH(change_date)
    ORDER BY month
")->fetchAll();

// 5. BENEFITS ENROLLMENT & HMO COVERAGE
$hmo_enrollment_count = $pdo->query("SELECT COUNT(*) as count FROM hmo_enrollments WHERE enrollment_status = 'Active'")->fetch()['count'];
$total_hmo_premium = $pdo->query("SELECT COALESCE(SUM(monthly_premium), 0) as total FROM hmo_enrollments WHERE enrollment_status = 'Active'")->fetch()['total'];

$hmo_coverage_types = $pdo->query("
    SELECT coverage_type, 
           COUNT(*) as count,
           COALESCE(SUM(monthly_premium), 0) as total_premium
    FROM hmo_enrollments 
    WHERE enrollment_status = 'Active'
    GROUP BY coverage_type
")->fetchAll();

$hmo_provider_distribution = $pdo->query("
    SELECT hmo_provider, 
           COUNT(*) as count,
           COALESCE(SUM(monthly_premium), 0) as total_premium
    FROM hmo_enrollments 
    WHERE enrollment_status = 'Active'
    GROUP BY hmo_provider
")->fetchAll();

// 6. CONTRACT MANAGEMENT
$active_contracts = $pdo->query("SELECT COUNT(*) as count FROM contracts WHERE status = 'Active'")->fetch()['count'];
$contracts_expiring_soon = $pdo->query("
    SELECT COUNT(*) as count 
    FROM contracts 
    WHERE status = 'Active' AND end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
")->fetch()['count'];

$contract_types = $pdo->query("
    SELECT contract_type, 
           COUNT(*) as count,
           AVG(salary) as avg_salary
    FROM contracts 
    GROUP BY contract_type
")->fetchAll();

// 7. PERFORMANCE ANALYTICS
$performance_distribution = $pdo->query("
    SELECT 
        CASE 
            WHEN performance_rating >= 9 THEN 'Excellent (9-10)'
            WHEN performance_rating >= 7 THEN 'Good (7-8)'
            WHEN performance_rating >= 5 THEN 'Average (5-6)'
            ELSE 'Needs Improvement (<5)'
        END as performance_group,
        COUNT(*) as count,
        AVG(performance_rating) as avg_rating
    FROM employees 
    WHERE status = 'Active'
    GROUP BY performance_group
")->fetchAll();

// Performance by department
$performance_by_dept = $pdo->query("
    SELECT department, 
           AVG(performance_rating) as avg_performance,
           COUNT(*) as employee_count
    FROM employees 
    WHERE status = 'Active'
    GROUP BY department
")->fetchAll();

// Performance vs Compensation
$performance_vs_salary = $pdo->query("
    SELECT 
        CASE 
            WHEN performance_rating >= 9 THEN 'Excellent (9-10)'
            WHEN performance_rating >= 7 THEN 'Good (7-8)'
            WHEN performance_rating >= 5 THEN 'Average (5-6)'
            ELSE 'Needs Improvement (<5)'
        END as performance_group,
        AVG(salary) as avg_salary,
        COUNT(*) as count
    FROM employees 
    WHERE status = 'Active'
    GROUP BY performance_group
")->fetchAll();

// 8. TURNOVER & RETENTION ANALYTICS
$current_year = date('Y');
$turnover_this_year = $pdo->query("SELECT COUNT(*) as count FROM employees WHERE status = 'Inactive' AND YEAR(termination_date) = $current_year")->fetch()['count'];
$turnover_rate = $total_employees > 0 ? ($turnover_this_year / $total_employees) * 100 : 0;

// Monthly turnover data
$monthly_turnover = $pdo->query("
    SELECT 
        MONTH(termination_date) as month,
        COUNT(*) as count 
    FROM employees 
    WHERE status = 'Inactive' AND YEAR(termination_date) = $current_year 
    GROUP BY MONTH(termination_date)
    ORDER BY month
")->fetchAll();

// 9. OVERTIME ANALYSIS
$total_overtime_hours = $pdo->query("SELECT COALESCE(SUM(overtime_hours), 0) as total FROM employees WHERE status = 'Active'")->fetch()['total'];
$avg_overtime_hours = $pdo->query("SELECT COALESCE(AVG(overtime_hours), 0) as avg FROM employees WHERE status = 'Active'")->fetch()['avg'];

$overtime_analysis = $pdo->query("
    SELECT 
        CASE 
            WHEN overtime_hours = 0 THEN 'No Overtime'
            WHEN overtime_hours <= 10 THEN '1-10 Hours'
            WHEN overtime_hours <= 20 THEN '11-20 Hours'
            ELSE '20+ Hours'
        END as overtime_group,
        COUNT(*) as count,
        AVG(overtime_hours) as avg_hours
    FROM employees 
    WHERE status = 'Active'
    GROUP BY overtime_group
")->fetchAll();

// 10. TENURE ANALYSIS
$tenure_distribution = $pdo->query("
    SELECT 
        CASE 
            WHEN TIMESTAMPDIFF(MONTH, hire_date, CURDATE()) < 12 THEN '< 1 Year'
            WHEN TIMESTAMPDIFF(MONTH, hire_date, CURDATE()) BETWEEN 12 AND 36 THEN '1-3 Years'
            WHEN TIMESTAMPDIFF(MONTH, hire_date, CURDATE()) BETWEEN 37 AND 60 THEN '3-5 Years'
            ELSE '> 5 Years'
        END as tenure_group,
        COUNT(*) as count,
        AVG(salary) as avg_salary,
        AVG(performance_rating) as avg_performance
    FROM employees 
    WHERE status = 'Active'
    GROUP BY tenure_group
")->fetchAll();

// Audit Logs - Track dashboard access
$user_id = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 'system';
$user_name = isset($_SESSION['name']) ? $_SESSION['name'] : 'Unknown User';
$action = "Accessed HR Analytics Dashboard";
$timestamp = date('Y-m-d H:i:s');

// Insert audit log
try {
    // Create audit_logs table if not exists
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS audit_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id VARCHAR(50),
            user_name VARCHAR(100),
            action VARCHAR(255),
            timestamp DATETIME,
            ip_address VARCHAR(45),
            user_agent TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");

    $audit_sql = "INSERT INTO audit_logs (user_id, user_name, action, timestamp, ip_address, user_agent) 
                  VALUES (?, ?, ?, ?, ?, ?)";
    $stmt = $pdo->prepare($audit_sql);
    $ip_address = $_SERVER['REMOTE_ADDR'];
    $user_agent = $_SERVER['HTTP_USER_AGENT'];
    $stmt->execute([$user_id, $user_name, $action, $timestamp, $ip_address, $user_agent]);
} catch (PDOException $e) {
    error_log("Audit log error: " . $e->getMessage());
}

// Fetch recent audit logs
try {
    $audit_logs = $pdo->query("
        SELECT user_name, action, timestamp, ip_address 
        FROM audit_logs 
        ORDER BY timestamp DESC 
        LIMIT 10
    ")->fetchAll();
} catch (PDOException $e) {
    $audit_logs = [];
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR Analytics Dashboard | HR System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.25/jspdf.plugin.autotable.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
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

        /* Enhanced Filter Styles */
        .filters-container {
            padding: 1.5rem;
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            margin: 1.5rem;
            transition: all 0.3s;
        }

        body.dark-mode .filters-container {
            background: var(--dark-card);
        }

        .filters-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }

        .filters-title {
            font-size: 1.2rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .filters-form {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            align-items: end;
        }

        .form-group {
            margin-bottom: 0;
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

        .filter-actions {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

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

        .btn-warning {
            background: var(--warning-color);
            color: #212529;
        }

        .btn-secondary {
            background: #6c757d;
            color: white;
        }

        .btn-sm {
            padding: 0.5rem 1rem;
            font-size: 0.9rem;
        }

        /* Enhanced Report Cards */
        .reports-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
            padding: 0 1.5rem 1.5rem;
        }

        .report-card {
            background: white;
            border-radius: var(--border-radius);
            padding: 1.5rem;
            box-shadow: var(--shadow);
            transition: all 0.3s;
            border-left: 4px solid var(--primary-color);
        }

        .report-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 0.5rem 2rem 0 rgba(58, 59, 69, 0.2);
        }

        body.dark-mode .report-card {
            background: var(--dark-card);
        }

        .report-card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid #e3e6f0;
        }

        body.dark-mode .report-card-header {
            border-bottom: 1px solid #4a5568;
        }

        .report-card-title {
            font-size: 1.1rem;
            font-weight: 600;
        }

        .report-card-actions {
            display: flex;
            gap: 0.5rem;
        }

        .stat-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1rem;
        }

        .stat-item {
            text-align: center;
            padding: 1rem;
            border-radius: var(--border-radius);
            background: #f8f9fc;
            transition: all 0.3s;
        }

        .stat-item:hover {
            background: #e9ecef;
            transform: scale(1.02);
        }

        body.dark-mode .stat-item {
            background: #2d3748;
        }

        body.dark-mode .stat-item:hover {
            background: #4a5568;
        }

        .stat-value {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
        }

        .stat-label {
            font-size: 0.8rem;
            color: #6c757d;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        body.dark-mode .stat-label {
            color: #a0aec0;
        }

        /* Chart Containers */
        .chart-container {
            height: 300px;
            margin-top: 1rem;
        }

        /* Enhanced Table Styles */
        .table-container {
            padding: 0 1.5rem 1.5rem;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            border-radius: var(--border-radius);
            overflow: hidden;
            box-shadow: var(--shadow);
        }

        body.dark-mode .data-table {
            background: #2d3748;
        }

        .data-table th {
            background: #f8f9fc;
            padding: 0.75rem;
            text-align: left;
            font-weight: 600;
            color: #4e73df;
            border-bottom: 1px solid #e3e6f0;
            position: sticky;
            top: 0;
        }

        body.dark-mode .data-table th {
            background: #2d3748;
            color: #63b3ed;
            border-bottom: 1px solid #4a5568;
        }

        .data-table td {
            padding: 0.75rem;
            border-bottom: 1px solid #e3e6f0;
        }

        body.dark-mode .data-table td {
            border-bottom: 1px solid #4a5568;
        }

        .data-table tr {
            transition: all 0.3s;
        }

        .data-table tr:hover {
            background: #f8f9fc;
            transform: scale(1.01);
        }

        body.dark-mode .data-table tr:hover {
            background: #2d3748;
        }

        /* Status badges */
        .status-badge {
            padding: 0.25rem 0.5rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .status-active {
            background: #d4edda;
            color: #155724;
        }

        body.dark-mode .status-active {
            background: #22543d;
            color: #9ae6b4;
        }

        .status-inactive {
            background: #f8d7da;
            color: #721c24;
        }

        body.dark-mode .status-inactive {
            background: #742a2a;
            color: #feb2b2;
        }

        .employment-badge {
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .badge-full-time {
            background: #d1ecf1;
            color: #0c5460;
        }

        .badge-part-time {
            background: #fff3cd;
            color: #856404;
        }

        .badge-contract {
            background: #d4edda;
            color: #155724;
        }

        .badge-probation {
            background: #f8d7da;
            color: #721c24;
        }

        /* Currency formatting */
        .currency {
            font-family: 'Courier New', monospace;
            font-weight: 600;
        }

        /* Loading States */
        .loading {
            opacity: 0.7;
            pointer-events: none;
        }

        .spinner {
            border: 2px solid #f3f3f3;
            border-top: 2px solid var(--primary-color);
            border-radius: 50%;
            width: 20px;
            height: 20px;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% {
                transform: rotate(0deg);
            }

            100% {
                transform: rotate(360deg);
            }
        }

        /* Theme Toggle */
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

        /* Main Content */
        .main-content {
            padding: 2rem;
            min-height: 100vh;
            background-color: var(--secondary-color);
            width: 100%;
        }

        body.dark-mode .main-content {
            background-color: var(--dark-bg);
        }

        /* Content Area */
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

        /* Page Header */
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

        /* Data Indicator */
        .data-indicator {
            padding: 0.25rem 0.75rem;
            background: var(--primary-color);
            color: white;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        /* Responsive */
        @media(max-width:768px) {
            .main-content {
                padding: 1rem;
            }

            .filters-form {
                grid-template-columns: 1fr;
            }

            .reports-grid {
                grid-template-columns: 1fr;
            }

            .stat-grid {
                grid-template-columns: 1fr;
            }

            .data-table {
                display: block;
                overflow-x: auto;
            }

            .page-title {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.5rem;
            }

            .filter-actions {
                flex-direction: column;
            }

            .btn {
                width: 100%;
                justify-content: center;
            }
        }

        @media(max-width:480px) {
            .main-content {
                padding: 0.8rem;
            }

            .filters-container {
                margin: 1rem;
                padding: 1rem;
            }

            .table-container {
                padding: 0 1rem 1rem;
            }

            .report-card {
                padding: 1rem;
            }

            .stat-item {
                padding: 0.75rem;
            }

            .stat-value {
                font-size: 1.25rem;
            }
        }

        /* AI Prediction Button */
        .btn-ai {
            background: linear-gradient(45deg, #FF6B6B, #FF8E53);
            color: white;
            font-weight: bold;
        }

        .btn-ai:hover {
            background: linear-gradient(45deg, #FF5252, #FF7B36);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(255, 107, 107, 0.3);
        }

        /* Audit Log Styles */
        .audit-log-item {
            padding: 0.75rem;
            border-bottom: 1px solid #e3e6f0;
            transition: all 0.3s;
        }

        body.dark-mode .audit-log-item {
            border-bottom: 1px solid #4a5568;
        }

        .audit-log-item:hover {
            background: #f8f9fc;
        }

        body.dark-mode .audit-log-item:hover {
            background: #2d3748;
        }

        .audit-action {
            font-weight: 600;
            color: var(--primary-color);
        }

        body.dark-mode .audit-action {
            color: #63b3ed;
        }

        .audit-timestamp {
            font-size: 0.8rem;
            color: #6c757d;
        }

        body.dark-mode .audit-timestamp {
            color: #a0aec0;
        }

        /* Scrollbar Styling */
        ::-webkit-scrollbar {
            width: 8px;
        }

        ::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 4px;
        }

        body.dark-mode ::-webkit-scrollbar-track {
            background: #2d3748;
        }

        ::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 4px;
        }

        body.dark-mode ::-webkit-scrollbar-thumb {
            background: #4a5568;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: #a8a8a8;
        }

        body.dark-mode ::-webkit-scrollbar-thumb:hover {
            background: #718096;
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
                    <i class="fas fa-chart-dashboard"></i> HR Analytics Dashboard
                </h1>
                <p class="page-subtitle">Comprehensive workforce analytics with complete data insights</p>
            </div>

            <!-- Filters Section -->
            <div class="filters-container">
                <div class="filters-header">
                    <h3 class="filters-title">
                        <i class="fas fa-filter"></i> Dashboard Filters
                    </h3>
                    <span class="data-indicator">COMPLETE DATA ANALYTICS</span>
                </div>
                <form method="GET" action="" class="filters-form" id="filterForm">
                    <div class="form-group">
                        <label class="form-label">Department</label>
                        <select class="form-select" name="department" id="departmentFilter">
                            <option value="all">All Departments</option>
                            <?php foreach ($dept_distribution as $row): ?>
                                <option value="<?php echo $row['department']; ?>"><?php echo $row['department']; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Employment Status</label>
                        <select class="form-select" name="employment_type" id="employmentFilter">
                            <option value="all">All Types</option>
                            <?php foreach ($employment_status_distribution as $row): ?>
                                <option value="<?php echo $row['employment_status']; ?>"><?php echo $row['employment_status']; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Employee Status</label>
                        <select class="form-select" name="status" id="statusFilter">
                            <option value="all">All Statuses</option>
                            <option value="Active">Active</option>
                            <option value="Inactive">Inactive</option>
                        </select>
                    </div>

                    <div class="filter-actions">
                        <button type="submit" class="btn btn-primary" id="applyFilters">
                            <i class="fas fa-filter"></i> Apply Filters
                        </button>
                        <a href="?" class="btn btn-secondary">
                            <i class="fas fa-times"></i> Clear
                        </a>
                        <button type="button" class="btn btn-success" onclick="exportReport('excel')">
                            <i class="fas fa-file-excel"></i> Excel
                        </button>
                        <button type="button" class="btn btn-danger" onclick="exportReport('pdf')">
                            <i class="fas fa-file-pdf"></i> PDF
                        </button>
                        <button type="button" class="btn btn-ai" onclick="predictAttrition()">
                            <i class="fas fa-robot"></i> Predict Attrition
                        </button>
                    </div>
                </form>
            </div>

            <!-- COMPREHENSIVE ANALYTICS DASHBOARD -->

            <!-- 1. OVERALL STATISTICS -->
            <div class="reports-grid">
                <div class="report-card">
                    <div class="report-card-header">
                        <h3 class="report-card-title">Workforce Overview</h3>
                        <span class="data-indicator">REAL-TIME</span>
                    </div>
                    <div class="stat-grid">
                        <div class="stat-item">
                            <div class="stat-value"><?php echo $total_employees; ?></div>
                            <div class="stat-label">Total Employees</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-value"><?php echo $active_employees; ?></div>
                            <div class="stat-label">Active Employees</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-value"><?php echo $inactive_employees; ?></div>
                            <div class="stat-label">Inactive Employees</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-value"><?php echo number_format($turnover_rate, 1); ?>%</div>
                            <div class="stat-label">Turnover Rate</div>
                        </div>
                    </div>
                </div>

                <div class="report-card">
                    <div class="report-card-header">
                        <h3 class="report-card-title">Compensation Summary</h3>
                    </div>
                    <div class="stat-grid">
                        <div class="stat-item">
                            <div class="stat-value currency">₱<?php echo number_format($total_payroll, 0); ?></div>
                            <div class="stat-label">Monthly Payroll</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-value currency">₱<?php echo number_format($avg_salary, 0); ?></div>
                            <div class="stat-label">Avg Salary</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-value currency">₱<?php echo number_format($total_bonus_payout, 0); ?></div>
                            <div class="stat-label">Bonus Payout</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-value currency">₱<?php echo number_format($total_hmo_premium, 0); ?></div>
                            <div class="stat-label">HMO Premium</div>
                        </div>
                    </div>
                </div>

                <div class="report-card">
                    <div class="report-card-header">
                        <h3 class="report-card-title">Employee Distribution</h3>
                    </div>
                    <div class="chart-container">
                        <canvas id="departmentChart"></canvas>
                    </div>
                </div>

                <div class="report-card">
                    <div class="report-card-header">
                        <h3 class="report-card-title">Gender Distribution</h3>
                    </div>
                    <div class="chart-container">
                        <canvas id="genderChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- 2. COMPENSATION ANALYTICS -->
            <div class="table-container">
                <div class="report-card">
                    <div class="report-card-header">
                        <h3 class="report-card-title">Department Compensation Analysis</h3>
                        <div class="report-card-actions">
                            <button class="btn btn-sm btn-primary" onclick="exportTable('department')">
                                <i class="fas fa-download"></i> Export
                            </button>
                        </div>
                    </div>
                    <table class="data-table" id="departmentTable">
                        <thead>
                            <tr>
                                <th>Department</th>
                                <th>Employees</th>
                                <th>Avg Salary</th>
                                <th>Min Salary</th>
                                <th>Max Salary</th>
                                <th>Avg Performance</th>
                                <th>HMO Coverage</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($salary_by_dept as $dept): ?>
                                <?php
                                // Get performance data for this department
                                $perf_stmt = $pdo->prepare("SELECT AVG(performance_rating) as avg_perf FROM employees WHERE department = ? AND status = 'Active'");
                                $perf_stmt->execute([$dept['department']]);
                                $perf_data = $perf_stmt->fetch();

                                // Get HMO coverage for this department
                                $hmo_stmt = $pdo->prepare("
                                    SELECT COUNT(DISTINCT e.id) as total, COUNT(DISTINCT h.id) as enrolled 
                                    FROM employees e 
                                    LEFT JOIN hmo_enrollments h ON e.id = h.employee_id AND h.enrollment_status = 'Active'
                                    WHERE e.department = ? AND e.status = 'Active'
                                ");
                                $hmo_stmt->execute([$dept['department']]);
                                $hmo_data = $hmo_stmt->fetch();
                                $hmo_coverage = $hmo_data['total'] > 0 ? round(($hmo_data['enrolled'] / $hmo_data['total']) * 100, 1) : 0;
                                ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($dept['department']); ?></strong></td>
                                    <td><?php echo $dept['employee_count']; ?></td>
                                    <td class="currency">₱<?php echo number_format($dept['avg_salary'], 0); ?></td>
                                    <td class="currency">₱<?php echo number_format($dept['min_salary'], 0); ?></td>
                                    <td class="currency">₱<?php echo number_format($dept['max_salary'], 0); ?></td>
                                    <td><?php echo number_format($perf_data['avg_perf'] ?? 0, 1); ?>/10</td>
                                    <td><?php echo $hmo_coverage; ?>%</td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 3. ADDITIONAL ANALYTICS CHARTS -->
            <div class="reports-grid">
                <!-- Bonus Distribution -->
                <div class="report-card">
                    <div class="report-card-header">
                        <h3 class="report-card-title">Bonus Distribution by Type</h3>
                    </div>
                    <div class="chart-container">
                        <canvas id="bonusTypeChart"></canvas>
                    </div>
                </div>

                <!-- Performance vs Salary -->
                <div class="report-card">
                    <div class="report-card-header">
                        <h3 class="report-card-title">Performance vs Compensation</h3>
                    </div>
                    <div class="chart-container">
                        <canvas id="performanceSalaryChart"></canvas>
                    </div>
                </div>

                <!-- HMO Coverage -->
                <div class="report-card">
                    <div class="report-card-header">
                        <h3 class="report-card-title">HMO Coverage</h3>
                    </div>
                    <div class="chart-container">
                        <canvas id="hmoCoverageChart"></canvas>
                    </div>
                </div>

                <!-- Contract Types -->
                <div class="report-card">
                    <div class="report-card-header">
                        <h3 class="report-card-title">Contract Distribution</h3>
                    </div>
                    <div class="chart-container">
                        <canvas id="contractChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- 4. TRENDS AND MOVEMENTS -->
            <div class="reports-grid">
                <!-- Turnover Trends -->
                <div class="report-card">
                    <div class="report-card-header">
                        <h3 class="report-card-title">Monthly Turnover Trends</h3>
                    </div>
                    <div class="chart-container">
                        <canvas id="turnoverChart"></canvas>
                    </div>
                </div>

                <!-- Salary Distribution -->
                <div class="report-card">
                    <div class="report-card-header">
                        <h3 class="report-card-title">Salary Distribution</h3>
                    </div>
                    <div class="chart-container">
                        <canvas id="salaryDistributionChart"></canvas>
                    </div>
                </div>

                <!-- Employee Tenure -->
                <div class="report-card">
                    <div class="report-card-header">
                        <h3 class="report-card-title">Employee Tenure</h3>
                    </div>
                    <div class="chart-container">
                        <canvas id="tenureChart"></canvas>
                    </div>
                </div>

                <!-- Overtime Analysis -->
                <div class="report-card">
                    <div class="report-card-header">
                        <h3 class="report-card-title">Overtime Analysis</h3>
                    </div>
                    <div class="chart-container">
                        <canvas id="overtimeChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- AUDIT LOGS SECTION -->
            <div class="table-container">
                <div class="report-card">
                    <div class="report-card-header">
                        <h3 class="report-card-title">Recent Audit Logs</h3>
                        <span class="data-indicator">SECURITY</span>
                    </div>
                    <div style="max-height: 300px; overflow-y: auto;">
                        <?php if (!empty($audit_logs)): ?>
                            <?php foreach ($audit_logs as $log): ?>
                                <div class='audit-log-item'>
                                    <div class='audit-action'><?php echo htmlspecialchars($log['action']); ?></div>
                                    <div>User: <?php echo htmlspecialchars($log['user_name']); ?> | IP: <?php echo htmlspecialchars($log['ip_address']); ?></div>
                                    <div class='audit-timestamp'><?php echo $log['timestamp']; ?></div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class='audit-log-item'>No audit logs found.</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // COMPREHENSIVE CHART INITIALIZATION
        document.addEventListener('DOMContentLoaded', function() {
            initializeAllCharts();
        });

        function initializeAllCharts() {
            // Department Distribution Chart
            const deptCtx = document.getElementById('departmentChart').getContext('2d');
            if (deptCtx) {
                const deptData = [<?php echo implode(', ', array_column($dept_distribution, 'count')); ?>];
                const deptLabels = [<?php echo "'" . implode("', '", array_column($dept_distribution, 'department')) . "'"; ?>];

                new Chart(deptCtx, {
                    type: 'bar',
                    data: {
                        labels: deptLabels,
                        datasets: [{
                            label: 'Employees',
                            data: deptData,
                            backgroundColor: '#4e73df'
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            y: {
                                beginAtZero: true
                            }
                        }
                    }
                });
            }

            // Gender Distribution Chart
            const genderCtx = document.getElementById('genderChart').getContext('2d');
            if (genderCtx) {
                const genderData = [
                    <?php
                    $gender_counts = [];
                    foreach ($gender_distribution as $row) {
                        $gender_counts[$row['gender']] = $row['count'];
                    }
                    echo ($gender_counts['Male'] ?? 0) . ', ' . ($gender_counts['Female'] ?? 0) . ', ' . ($gender_counts['Other'] ?? 0);
                    ?>
                ];

                new Chart(genderCtx, {
                    type: 'doughnut',
                    data: {
                        labels: ['Male', 'Female', 'Other'],
                        datasets: [{
                            data: genderData,
                            backgroundColor: ['#4e73df', '#1cc88a', '#36b9cc']
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'bottom'
                            }
                        }
                    }
                });
            }

            // Bonus Type Chart
            const bonusTypeCtx = document.getElementById('bonusTypeChart').getContext('2d');
            if (bonusTypeCtx) {
                const bonusData = [<?php echo implode(', ', array_column($bonus_by_type, 'total')); ?>];
                const bonusLabels = [<?php echo "'" . implode("', '", array_column($bonus_by_type, 'bonus_type')) . "'"; ?>];

                new Chart(bonusTypeCtx, {
                    type: 'pie',
                    data: {
                        labels: bonusLabels,
                        datasets: [{
                            data: bonusData,
                            backgroundColor: ['#4e73df', '#1cc88a', '#36b9cc', '#f6c23e', '#e74a3b']
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'bottom'
                            }
                        }
                    }
                });
            }

            // Performance vs Salary Chart
            const performanceSalaryCtx = document.getElementById('performanceSalaryChart').getContext('2d');
            if (performanceSalaryCtx) {
                const performanceData = [<?php echo implode(', ', array_column($performance_vs_salary, 'avg_salary')); ?>];
                const performanceLabels = [<?php echo "'" . implode("', '", array_column($performance_vs_salary, 'performance_group')) . "'"; ?>];

                new Chart(performanceSalaryCtx, {
                    type: 'bar',
                    data: {
                        labels: performanceLabels,
                        datasets: [{
                            label: 'Average Salary',
                            data: performanceData,
                            backgroundColor: '#1cc88a'
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    callback: function(value) {
                                        return '₱' + value.toLocaleString();
                                    }
                                }
                            }
                        }
                    }
                });
            }

            // HMO Coverage Chart
            const hmoCtx = document.getElementById('hmoCoverageChart').getContext('2d');
            if (hmoCtx) {
                const hmoData = [<?php echo implode(', ', array_column($hmo_coverage_types, 'count')); ?>];
                const hmoLabels = [<?php echo "'" . implode("', '", array_column($hmo_coverage_types, 'coverage_type')) . "'"; ?>];

                new Chart(hmoCtx, {
                    type: 'doughnut',
                    data: {
                        labels: hmoLabels,
                        datasets: [{
                            data: hmoData,
                            backgroundColor: ['#4e73df', '#1cc88a']
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'bottom'
                            }
                        }
                    }
                });
            }

            // Contract Chart
            const contractCtx = document.getElementById('contractChart').getContext('2d');
            if (contractCtx) {
                const contractData = [<?php echo implode(', ', array_column($contract_types, 'count')); ?>];
                const contractLabels = [<?php echo "'" . implode("', '", array_column($contract_types, 'contract_type')) . "'"; ?>];

                new Chart(contractCtx, {
                    type: 'pie',
                    data: {
                        labels: contractLabels,
                        datasets: [{
                            data: contractData,
                            backgroundColor: ['#4e73df', '#1cc88a', '#36b9cc']
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'bottom'
                            }
                        }
                    }
                });
            }

            // Turnover Chart
            const turnoverCtx = document.getElementById('turnoverChart').getContext('2d');
            if (turnoverCtx) {
                const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                const monthlyData = new Array(12).fill(0);
                <?php foreach ($monthly_turnover as $row): ?>
                    monthlyData[<?php echo $row['month'] - 1; ?>] = <?php echo $row['count']; ?>;
                <?php endforeach; ?>

                new Chart(turnoverCtx, {
                    type: 'line',
                    data: {
                        labels: months,
                        datasets: [{
                            label: 'Monthly Turnover',
                            data: monthlyData,
                            borderColor: '#e74a3b',
                            backgroundColor: 'rgba(231, 74, 59, 0.1)',
                            borderWidth: 2,
                            fill: true,
                            tension: 0.4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            y: {
                                beginAtZero: true
                            }
                        }
                    }
                });
            }

            // Salary Distribution Chart
            const salaryDistCtx = document.getElementById('salaryDistributionChart').getContext('2d');
            if (salaryDistCtx) {
                const salaryData = [<?php echo implode(', ', array_column($salary_distribution, 'count')); ?>];
                const salaryLabels = [<?php echo "'" . implode("', '", array_column($salary_distribution, 'salary_range')) . "'"; ?>];

                new Chart(salaryDistCtx, {
                    type: 'bar',
                    data: {
                        labels: salaryLabels,
                        datasets: [{
                            label: 'Employees',
                            data: salaryData,
                            backgroundColor: '#36b9cc'
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            y: {
                                beginAtZero: true
                            }
                        }
                    }
                });
            }

            // Tenure Chart
            const tenureCtx = document.getElementById('tenureChart').getContext('2d');
            if (tenureCtx) {
                const tenureData = [<?php echo implode(', ', array_column($tenure_distribution, 'count')); ?>];
                const tenureLabels = [<?php echo "'" . implode("', '", array_column($tenure_distribution, 'tenure_group')) . "'"; ?>];

                new Chart(tenureCtx, {
                    type: 'doughnut',
                    data: {
                        labels: tenureLabels,
                        datasets: [{
                            data: tenureData,
                            backgroundColor: ['#4e73df', '#1cc88a', '#36b9cc', '#f6c23e']
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'bottom'
                            }
                        }
                    }
                });
            }

            // Overtime Chart
            const overtimeCtx = document.getElementById('overtimeChart').getContext('2d');
            if (overtimeCtx) {
                const overtimeData = [<?php echo implode(', ', array_column($overtime_analysis, 'count')); ?>];
                const overtimeLabels = [<?php echo "'" . implode("', '", array_column($overtime_analysis, 'overtime_group')) . "'"; ?>];

                new Chart(overtimeCtx, {
                    type: 'pie',
                    data: {
                        labels: overtimeLabels,
                        datasets: [{
                            data: overtimeData,
                            backgroundColor: ['#4e73df', '#1cc88a', '#36b9cc', '#f6c23e']
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'bottom'
                            }
                        }
                    }
                });
            }
        }

        // Export Functions
        function exportReport(type) {
            if (type === 'excel') {
                exportToExcel();
            } else if (type === 'pdf') {
                exportToPDF();
            }
        }

        function exportToExcel() {
            try {
                const wb = XLSX.utils.book_new();
                const deptTable = document.getElementById('departmentTable');
                const ws1 = XLSX.utils.table_to_sheet(deptTable);
                XLSX.utils.book_append_sheet(wb, ws1, 'Department Analytics');
                XLSX.writeFile(wb, `HR_Complete_Analytics_${new Date().toISOString().split('T')[0]}.xlsx`);
            } catch (error) {
                console.error('Error exporting to Excel:', error);
                alert('Error exporting to Excel. Please try again.');
            }
        }

        function exportToPDF() {
            try {
                const {
                    jsPDF
                } = window.jspdf;
                const doc = new jsPDF();

                doc.setFontSize(20);
                doc.text('HR Analytics Dashboard Report', 20, 20);
                doc.setFontSize(12);
                doc.text(`Generated on: ${new Date().toLocaleDateString()}`, 20, 30);

                // Add comprehensive statistics
                doc.setFontSize(16);
                doc.text('Comprehensive HR Analytics', 20, 50);

                doc.setFontSize(12);
                doc.text(`Total Employees: ${<?php echo $total_employees; ?>}`, 20, 60);
                doc.text(`Active Employees: ${<?php echo $active_employees; ?>}`, 20, 70);
                doc.text(`Monthly Payroll: ₱${<?php echo number_format($total_payroll, 0); ?>}`, 20, 80);
                doc.text(`Turnover Rate: ${<?php echo number_format($turnover_rate, 1); ?>}%`, 20, 90);

                doc.save(`HR_Complete_Analytics_${new Date().toISOString().split('T')[0]}.pdf`);
            } catch (error) {
                console.error('Error exporting to PDF:', error);
                alert('Error exporting to PDF. Please try again.');
            }
        }

        function exportTable(tableId) {
            const table = document.getElementById(tableId + 'Table');
            if (!table) {
                console.error('Table not found:', tableId + 'Table');
                return;
            }

            try {
                const ws = XLSX.utils.table_to_sheet(table);
                const wb = XLSX.utils.book_new();
                XLSX.utils.book_append_sheet(wb, ws, 'Sheet1');
                XLSX.writeFile(wb, `${tableId}_analytics_${new Date().toISOString().split('T')[0]}.xlsx`);
            } catch (error) {
                console.error('Error exporting table:', error);
                alert('Error exporting table. Please try again.');
            }
        }

        function predictAttrition() {
            window.location.href = '../ai/ai.php';
        }

        // Loading state for filters
        const filterForm = document.getElementById('filterForm');
        if (filterForm) {
            filterForm.addEventListener('submit', function(e) {
                e.preventDefault();
                const submitBtn = document.getElementById('applyFilters');
                if (submitBtn) {
                    submitBtn.innerHTML = '<div class="spinner"></div> Applying...';
                    submitBtn.disabled = true;
                    setTimeout(() => {
                        this.submit();
                    }, 500);
                }
            });
        }

        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            if (e.ctrlKey || e.metaKey) {
                switch (e.key) {
                    case 'e':
                        e.preventDefault();
                        exportReport('excel');
                        break;
                    case 'p':
                        e.preventDefault();
                        exportReport('pdf');
                        break;
                    case 'a':
                        e.preventDefault();
                        predictAttrition();
                        break;
                }
            }
        });

        console.log('Keyboard shortcuts: Ctrl+E (Excel), Ctrl+P (PDF), Ctrl+A (Predict Attrition)');
    </script>
</body>

</html>
<?php
ob_end_flush();
?>