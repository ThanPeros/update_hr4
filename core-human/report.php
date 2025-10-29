<?php
// Start output buffering at the VERY beginning
ob_start();
session_start();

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

include '../config/db.php';

// Handle Export Requests - must be processed before HTML
if (isset($_GET['export'])) {
    $export_type = $_GET['export'];
    $filters = $_GET;

    // Generate export file
    generateExport($export_type, $filters, $conn);
    exit;
}

// Get filter parameters with proper validation
$department_filter = isset($_GET['department']) ? $conn->real_escape_string($_GET['department']) : '';
$status_filter = isset($_GET['status']) ? $conn->real_escape_string($_GET['status']) : '';
$employment_type_filter = isset($_GET['employment_type']) ? $conn->real_escape_string($_GET['employment_type']) : '';
$search_term = isset($_GET['search']) ? $conn->real_escape_string($_GET['search']) : '';

// Build WHERE clause for filters
$where_conditions = [];
$query_params = [];
$types = '';

if (!empty($department_filter)) {
    $where_conditions[] = "department = ?";
    $query_params[] = $department_filter;
    $types .= 's';
}

if (!empty($status_filter)) {
    $where_conditions[] = "status = ?";
    $query_params[] = $status_filter;
    $types .= 's';
}

if (!empty($employment_type_filter)) {
    $where_conditions[] = "employment_status = ?";
    $query_params[] = $employment_type_filter;
    $types .= 's';
}

if (!empty($search_term)) {
    $where_conditions[] = "(name LIKE ? OR job_title LIKE ? OR department LIKE ?)";
    $query_params[] = "%$search_term%";
    $query_params[] = "%$search_term%";
    $query_params[] = "%$search_term%";
    $types .= 'sss';
}

$where_clause = '';
if (!empty($where_conditions)) {
    $where_clause = 'WHERE ' . implode(' AND ', $where_conditions);
}

// Fetch employees with filters
$employees_sql = "SELECT * FROM employees $where_clause ORDER BY department, name";
$stmt = $conn->prepare($employees_sql);

if ($stmt === false) {
    die("Error preparing statement: " . $conn->error);
}

if (!empty($query_params)) {
    $stmt->bind_param($types, ...$query_params);
}

$stmt->execute();
$employees_result = $stmt->get_result();
$filtered_employees = [];
if ($employees_result) {
    $filtered_employees = $employees_result->fetch_all(MYSQLI_ASSOC);
}

// Fetch departments for filter dropdown
$departments_sql = "SELECT DISTINCT department FROM employees ORDER BY department";
$departments_result = $conn->query($departments_sql);
$departments = [];
if ($departments_result) {
    while ($row = $departments_result->fetch_assoc()) {
        $departments[] = $row['department'];
    }
}

// Headcount statistics
$headcount_sql = "SELECT 
                    department,
                    COUNT(*) as total,
                    COUNT(CASE WHEN status = 'Active' THEN 1 END) as active,
                    COUNT(CASE WHEN status = 'Inactive' THEN 1 END) as inactive,
                    COUNT(CASE WHEN employment_status = 'Full-Time' THEN 1 END) as full_time,
                    COUNT(CASE WHEN employment_status = 'Part-Time' THEN 1 END) as part_time,
                    COUNT(CASE WHEN employment_status = 'Contract' THEN 1 END) as contract,
                    COUNT(CASE WHEN employment_status = 'Probation' THEN 1 END) as probation,
                    AVG(salary) as avg_salary,
                    AVG(age) as avg_age
                  FROM employees 
                  GROUP BY department 
                  ORDER BY total DESC";

$headcount_result = $conn->query($headcount_sql);
$headcount_data = [];
if ($headcount_result) {
    $headcount_data = $headcount_result->fetch_all(MYSQLI_ASSOC);
}

// Overall statistics
$overall_stats_sql = "SELECT 
                        COUNT(*) as total_employees,
                        COUNT(CASE WHEN status = 'Active' THEN 1 END) as active_employees,
                        COUNT(CASE WHEN gender = 'Male' THEN 1 END) as male_count,
                        COUNT(CASE WHEN gender = 'Female' THEN 1 END) as female_count,
                        AVG(salary) as overall_avg_salary,
                        AVG(age) as overall_avg_age,
                        SUM(salary) as total_payroll,
                        MAX(salary) as max_salary,
                        MIN(salary) as min_salary
                      FROM employees";

$overall_stats_result = $conn->query($overall_stats_sql);
$overall_stats = [
    'total_employees' => 0,
    'active_employees' => 0,
    'male_count' => 0,
    'female_count' => 0,
    'overall_avg_salary' => 0,
    'overall_avg_age' => 0
];
if ($overall_stats_result) {
    $overall_stats = $overall_stats_result->fetch_assoc() ?: $overall_stats;
}

// Employment type statistics
$employment_stats_sql = "SELECT 
                           employment_status,
                           COUNT(*) as count,
                           AVG(salary) as avg_salary
                         FROM employees 
                         WHERE status = 'Active'
                         GROUP BY employment_status 
                         ORDER BY count DESC";

$employment_stats_result = $conn->query($employment_stats_sql);
$employment_stats = [];
if ($employment_stats_result) {
    $employment_stats = $employment_stats_result->fetch_all(MYSQLI_ASSOC);
}

// Salary distribution
$salary_distribution_sql = "SELECT 
                              CASE 
                                WHEN salary < 50000 THEN 'Below ₱50k'
                                WHEN salary BETWEEN 50000 AND 75000 THEN '₱50k - ₱75k'
                                WHEN salary BETWEEN 75001 AND 100000 THEN '₱75k - ₱100k'
                                WHEN salary > 100000 THEN 'Above ₱100k'
                              END as salary_range,
                              COUNT(*) as employee_count
                            FROM employees 
                            WHERE status = 'Active'
                            GROUP BY salary_range 
                            ORDER BY MIN(salary)";

$salary_distribution_result = $conn->query($salary_distribution_sql);
$salary_distribution = [];
if ($salary_distribution_result) {
    $salary_distribution = $salary_distribution_result->fetch_all(MYSQLI_ASSOC);
}

// Recent hires (last 6 months)
$recent_hires_sql = "SELECT name, department, job_title, hire_date 
                     FROM employees 
                     WHERE hire_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH) 
                     ORDER BY hire_date DESC 
                     LIMIT 10";

$recent_hires_result = $conn->query($recent_hires_sql);
$recent_hires = [];
if ($recent_hires_result) {
    $recent_hires = $recent_hires_result->fetch_all(MYSQLI_ASSOC);
}

// Close connection
$conn->close();

// Export Function
function generateExport($type, $filters, $conn)
{
    // Clear any output buffers
    while (ob_get_level()) {
        ob_end_clean();
    }

    // Build query based on filters
    $where_conditions = [];
    $query_params = [];
    $types = '';

    if (!empty($filters['department'])) {
        $where_conditions[] = "department = ?";
        $query_params[] = $filters['department'];
        $types .= 's';
    }

    if (!empty($filters['status'])) {
        $where_conditions[] = "status = ?";
        $query_params[] = $filters['status'];
        $types .= 's';
    }

    if (!empty($filters['employment_type'])) {
        $where_conditions[] = "employment_status = ?";
        $query_params[] = $filters['employment_type'];
        $types .= 's';
    }

    $where_clause = '';
    if (!empty($where_conditions)) {
        $where_clause = 'WHERE ' . implode(' AND ', $where_conditions);
    }

    $sql = "SELECT * FROM employees $where_clause ORDER BY department, name";
    $stmt = $conn->prepare($sql);

    if ($stmt === false) {
        die("Error preparing export statement: " . $conn->error);
    }

    if (!empty($query_params)) {
        $stmt->bind_param($types, ...$query_params);
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $employees = [];
    if ($result) {
        $employees = $result->fetch_all(MYSQLI_ASSOC);
    }

    if ($type === 'excel') {
        exportToExcel($employees, $filters);
    } elseif ($type === 'pdf') {
        exportToPDF($employees, $filters);
    } elseif ($type === 'csv') {
        exportToCSV($employees, $filters);
    }
}

function exportToExcel($employees, $filters)
{
    // Clear output buffer
    while (ob_get_level()) {
        ob_end_clean();
    }

    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="employee_report_' . date('Y-m-d') . '.xls"');

    echo "<html>";
    echo "<head>";
    echo "<meta charset='UTF-8'>";
    echo "<style>
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #f2f2f2; font-weight: bold; }
        .header { background-color: #4e73df; color: white; padding: 10px; }
    </style>";
    echo "</head>";
    echo "<body>";

    echo "<div class='header'>";
    echo "<h2>Employee Report</h2>";
    echo "<p>Generated on: " . date('F j, Y g:i A') . "</p>";
    echo "<p>Filters: " . getFilterDescription($filters) . "</p>";
    echo "</div>";

    echo "<table>";
    echo "<tr>
        <th>ID</th>
        <th>Name</th>
        <th>Department</th>
        <th>Position</th>
        <th>Employment Type</th>
        <th>Status</th>
        <th>Salary</th>
        <th>Hire Date</th>
        <th>Age</th>
        <th>Gender</th>
    </tr>";

    foreach ($employees as $employee) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($employee['id'] ?? '') . "</td>";
        echo "<td>" . htmlspecialchars($employee['name'] ?? '') . "</td>";
        echo "<td>" . htmlspecialchars($employee['department'] ?? '') . "</td>";
        echo "<td>" . htmlspecialchars($employee['job_title'] ?? '') . "</td>";
        echo "<td>" . htmlspecialchars($employee['employment_status'] ?? '') . "</td>";
        echo "<td>" . htmlspecialchars($employee['status'] ?? '') . "</td>";
        echo "<td>₱" . number_format($employee['salary'] ?? 0, 2) . "</td>";
        echo "<td>" . htmlspecialchars($employee['hire_date'] ?? '') . "</td>";
        echo "<td>" . htmlspecialchars($employee['age'] ?? '') . "</td>";
        echo "<td>" . htmlspecialchars($employee['gender'] ?? '') . "</td>";
        echo "</tr>";
    }

    echo "</table>";
    echo "</body></html>";
    exit;
}

function exportToPDF($employees, $filters)
{
    // Clear output buffer
    while (ob_get_level()) {
        ob_end_clean();
    }

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="employee_report_' . date('Y-m-d') . '.pdf"');

    // Simple HTML version for printing
    echo "<html>";
    echo "<head>";
    echo "<meta charset='UTF-8'>";
    echo "<style>
        @media print {
            body { font-family: Arial, sans-serif; margin: 20px; }
            table { border-collapse: collapse; width: 100%; font-size: 12px; }
            th, td { border: 1px solid #000; padding: 6px; text-align: left; }
            th { background-color: #f2f2f2; }
            .header { background-color: #4e73df; color: white; padding: 10px; margin-bottom: 20px; }
            .footer { margin-top: 20px; text-align: center; font-size: 10px; }
        }
    </style>";
    echo "</head>";
    echo "<body>";

    echo "<div class='header'>";
    echo "<h2>Employee Report</h2>";
    echo "<p>Generated on: " . date('F j, Y g:i A') . "</p>";
    echo "<p>Filters: " . getFilterDescription($filters) . "</p>";
    echo "<p>Total Employees: " . count($employees) . "</p>";
    echo "</div>";

    echo "<table>";
    echo "<tr>
        <th>ID</th>
        <th>Name</th>
        <th>Department</th>
        <th>Position</th>
        <th>Type</th>
        <th>Status</th>
        <th>Salary</th>
        <th>Hire Date</th>
    </tr>";

    foreach ($employees as $employee) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($employee['id'] ?? '') . "</td>";
        echo "<td>" . htmlspecialchars($employee['name'] ?? '') . "</td>";
        echo "<td>" . htmlspecialchars($employee['department'] ?? '') . "</td>";
        echo "<td>" . htmlspecialchars($employee['job_title'] ?? '') . "</td>";
        echo "<td>" . htmlspecialchars($employee['employment_status'] ?? '') . "</td>";
        echo "<td>" . htmlspecialchars($employee['status'] ?? '') . "</td>";
        echo "<td>₱" . number_format($employee['salary'] ?? 0, 2) . "</td>";
        echo "<td>" . date('M j, Y', strtotime($employee['hire_date'] ?? 'now')) . "</td>";
        echo "</tr>";
    }

    echo "</table>";

    echo "<div class='footer'>";
    echo "<p>Confidential HR Report - Generated by HR System</p>";
    echo "</div>";

    echo "<script>window.print(); setTimeout(() => window.close(), 1000);</script>";
    echo "</body></html>";
    exit;
}

function exportToCSV($employees, $filters)
{
    // Clear output buffer
    while (ob_get_level()) {
        ob_end_clean();
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="employee_report_' . date('Y-m-d') . '.csv"');

    $output = fopen('php://output', 'w');

    // Add BOM for UTF-8
    fputs($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

    // Header row
    fputcsv($output, [
        'Employee ID',
        'Full Name',
        'Department',
        'Job Title',
        'Employment Type',
        'Status',
        'Salary',
        'Hire Date',
        'Age',
        'Gender'
    ]);

    // Data rows
    foreach ($employees as $employee) {
        fputcsv($output, [
            $employee['id'] ?? '',
            $employee['name'] ?? '',
            $employee['department'] ?? '',
            $employee['job_title'] ?? '',
            $employee['employment_status'] ?? '',
            $employee['status'] ?? '',
            '₱' . number_format($employee['salary'] ?? 0, 2),
            $employee['hire_date'] ?? '',
            $employee['age'] ?? '',
            $employee['gender'] ?? ''
        ]);
    }

    fclose($output);
    exit;
}

function getFilterDescription($filters)
{
    $descriptions = [];

    if (!empty($filters['department'])) {
        $descriptions[] = "Department: " . $filters['department'];
    }

    if (!empty($filters['status'])) {
        $descriptions[] = "Status: " . $filters['status'];
    }

    if (!empty($filters['employment_type'])) {
        $descriptions[] = "Employment Type: " . $filters['employment_type'];
    }

    if (!empty($filters['search'])) {
        $descriptions[] = "Search: " . $filters['search'];
    }

    return empty($descriptions) ? 'All Employees' : implode(', ', $descriptions);
}

// Include sidebar after all processing is done
include '../includes/sidebar.php';
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR Reports & Analytics | HR System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.25/jspdf.plugin.autotable.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
    <style>
        /* Your existing CSS styles remain the same */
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

        /* Real-time Updates */
        .live-indicator {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            background: var(--success-color);
            color: white;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% {
                opacity: 1;
            }

            50% {
                opacity: 0.7;
            }

            100% {
                opacity: 1;
            }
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

        /* Enhanced Export Section */
        .export-section {
            padding: 1.5rem;
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            margin: 1.5rem;
        }

        body.dark-mode .export-section {
            background: var(--dark-card);
        }

        .export-options {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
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

            .export-options {
                flex-direction: column;
            }

            .page-title {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.5rem;
            }
        }

        @media(max-width:480px) {
            .main-content {
                padding: 0.8rem;
            }

            .filters-container,
            .export-section {
                margin: 1rem;
                padding: 1rem;
            }

            .table-container {
                padding: 0 1rem 1rem;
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
                    Core Human Capital Report & Analytics
                </h1>
                <p class="page-subtitle">Real-time workforce analytics and comprehensive reporting</p>
            </div>

            <!-- Filters Section -->
            <div class="filters-container">
                <div class="filters-header">
                    <h3 class="filters-title">
                        <i class="fas fa-filter"></i> Report Filters
                    </h3>
                </div>
                <form method="GET" action="" class="filters-form" id="filterForm">
                    <div class="form-group">
                        <label class="form-label">Department</label>
                        <select class="form-select" name="department" id="departmentFilter">
                            <option value="">All Departments</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?php echo htmlspecialchars($dept); ?>"
                                    <?php echo $department_filter === $dept ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($dept); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Employment Status</label>
                        <select class="form-select" name="employment_type" id="employmentFilter">
                            <option value="">All Types</option>
                            <option value="Full-Time" <?php echo $employment_type_filter === 'Full-Time' ? 'selected' : ''; ?>>Full-Time</option>
                            <option value="Part-Time" <?php echo $employment_type_filter === 'Part-Time' ? 'selected' : ''; ?>>Part-Time</option>
                            <option value="Contract" <?php echo $employment_type_filter === 'Contract' ? 'selected' : ''; ?>>Contract</option>
                            <option value="Probation" <?php echo $employment_type_filter === 'Probation' ? 'selected' : ''; ?>>Probation</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Employee Status</label>
                        <select class="form-select" name="status" id="statusFilter">
                            <option value="">All Statuses</option>
                            <option value="Active" <?php echo $status_filter === 'Active' ? 'selected' : ''; ?>>Active</option>
                            <option value="Inactive" <?php echo $status_filter === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Search</label>
                        <input type="text" class="form-input" name="search" id="searchFilter"
                            placeholder="Name, position, or department..."
                            value="<?php echo htmlspecialchars($search_term); ?>">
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
                        <button type="button" class="btn btn-warning" onclick="exportReport('csv')">
                            <i class="fas fa-file-csv"></i> CSV
                        </button>
                    </div>
                </form>
            </div>

            <!-- Real-time Statistics -->
            <div class="reports-grid">
                <div class="report-card">
                    <div class="report-card-header">
                        <h3 class="report-card-title">Overall Statistics</h3>
                        <span class="live-indicator">LIVE</span>
                    </div>
                    <div class="stat-grid">
                        <div class="stat-item">
                            <div class="stat-value"><?php echo $overall_stats['total_employees']; ?></div>
                            <div class="stat-label">Total Employees</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-value"><?php echo $overall_stats['active_employees']; ?></div>
                            <div class="stat-label">Active Employees</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-value" class="currency">₱<?php echo number_format($overall_stats['overall_avg_salary'], 2); ?></div>
                            <div class="stat-label">Avg Salary</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-value"><?php echo number_format($overall_stats['overall_avg_age'], 1); ?></div>
                            <div class="stat-label">Avg Age</div>
                        </div>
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

                <div class="report-card">
                    <div class="report-card-header">
                        <h3 class="report-card-title">Employment Type</h3>
                    </div>
                    <div class="chart-container">
                        <canvas id="employmentChart"></canvas>
                    </div>
                </div>

                <div class="report-card">
                    <div class="report-card-header">
                        <h3 class="report-card-title">Salary Distribution</h3>
                    </div>
                    <div class="chart-container">
                        <canvas id="salaryChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Department Headcount -->
            <div class="table-container">
                <div class="report-card">
                    <div class="report-card-header">
                        <h3 class="report-card-title">Department Headcount Analysis</h3>
                        <button class="btn btn-sm btn-primary" onclick="exportTable('headcount')">
                            <i class="fas fa-download"></i> Export
                        </button>
                    </div>
                    <table class="data-table" id="headcountTable">
                        <thead>
                            <tr>
                                <th>Department</th>
                                <th>Total</th>
                                <th>Active</th>
                                <th>Full-Time</th>
                                <th>Part-Time</th>
                                <th>Contract</th>
                                <th>Probation</th>
                                <th>Avg Salary</th>
                                <th>Avg Age</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($headcount_data as $dept): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($dept['department']); ?></strong></td>
                                    <td><?php echo $dept['total']; ?></td>
                                    <td><?php echo $dept['active']; ?></td>
                                    <td><?php echo $dept['full_time']; ?></td>
                                    <td><?php echo $dept['part_time']; ?></td>
                                    <td><?php echo $dept['contract']; ?></td>
                                    <td><?php echo $dept['probation']; ?></td>
                                    <td class="currency">₱<?php echo number_format($dept['avg_salary'], 2); ?></td>
                                    <td><?php echo number_format($dept['avg_age'], 1); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Employee List -->
            <div class="table-container">
                <div class="report-card">
                    <div class="report-card-header">
                        <h3 class="report-card-title">
                            Employee List
                            <small>(<?php echo count($filtered_employees); ?> employees found)</small>
                        </h3>
                        <div class="report-card-actions">
                            <button class="btn btn-sm btn-primary" onclick="exportTable('employees')">
                                <i class="fas fa-download"></i> Export
                            </button>
                            <button class="btn btn-sm btn-success" onclick="printTable('employees')">
                                <i class="fas fa-print"></i> Print
                            </button>
                        </div>
                    </div>
                    <table class="data-table" id="employeesTable">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Department</th>
                                <th>Position</th>
                                <th>Employment Type</th>
                                <th>Status</th>
                                <th>Salary</th>
                                <th>Hire Date</th>
                                <th>Age</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($filtered_employees) > 0): ?>
                                <?php foreach ($filtered_employees as $employee): ?>
                                    <tr>
                                        <td><?php echo $employee['id']; ?></td>
                                        <td><strong><?php echo htmlspecialchars($employee['name']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($employee['department']); ?></td>
                                        <td><?php echo htmlspecialchars($employee['job_title']); ?></td>
                                        <td>
                                            <?php
                                            $badge_class = '';
                                            switch ($employee['employment_status']) {
                                                case 'Full-Time':
                                                    $badge_class = 'badge-full-time';
                                                    break;
                                                case 'Part-Time':
                                                    $badge_class = 'badge-part-time';
                                                    break;
                                                case 'Contract':
                                                    $badge_class = 'badge-contract';
                                                    break;
                                                case 'Probation':
                                                    $badge_class = 'badge-probation';
                                                    break;
                                                default:
                                                    $badge_class = 'badge-full-time';
                                            }
                                            ?>
                                            <span class="employment-badge <?php echo $badge_class; ?>">
                                                <?php echo $employee['employment_status']; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="status-badge <?php echo $employee['status'] === 'Active' ? 'status-active' : 'status-inactive'; ?>">
                                                <?php echo $employee['status']; ?>
                                            </span>
                                        </td>
                                        <td class="currency">₱<?php echo number_format($employee['salary'], 2); ?></td>
                                        <td><?php echo date('M j, Y', strtotime($employee['hire_date'])); ?></td>
                                        <td><?php echo $employee['age']; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="9" style="text-align: center;">No employees found matching your filters.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Initialize Charts
        document.addEventListener('DOMContentLoaded', function() {
            initializeCharts();
            setupRealTimeUpdates();
        });

        function initializeCharts() {
            // Gender Distribution Chart
            const genderCtx = document.getElementById('genderChart').getContext('2d');
            if (genderCtx) {
                window.genderChart = new Chart(genderCtx, {
                    type: 'doughnut',
                    data: {
                        labels: ['Male', 'Female', 'Other'],
                        datasets: [{
                            data: [
                                <?php echo $overall_stats['male_count']; ?>,
                                <?php echo $overall_stats['female_count']; ?>,
                                <?php echo max(0, $overall_stats['total_employees'] - $overall_stats['male_count'] - $overall_stats['female_count']); ?>
                            ],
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

            // Employment Type Chart
            const employmentCtx = document.getElementById('employmentChart').getContext('2d');
            if (employmentCtx) {
                window.employmentChart = new Chart(employmentCtx, {
                    type: 'pie',
                    data: {
                        labels: <?php echo json_encode(array_column($employment_stats, 'employment_status')); ?>,
                        datasets: [{
                            data: <?php echo json_encode(array_column($employment_stats, 'count')); ?>,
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

            // Salary Distribution Chart
            const salaryCtx = document.getElementById('salaryChart').getContext('2d');
            if (salaryCtx) {
                window.salaryChart = new Chart(salaryCtx, {
                    type: 'bar',
                    data: {
                        labels: <?php echo json_encode(array_column($salary_distribution, 'salary_range')); ?>,
                        datasets: [{
                            label: 'Employees',
                            data: <?php echo json_encode(array_column($salary_distribution, 'employee_count')); ?>,
                            backgroundColor: '#4e73df'
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    stepSize: 1
                                }
                            }
                        }
                    }
                });
            }
        }

        function setupRealTimeUpdates() {
            // Auto-refresh data every 30 seconds
            setInterval(() => {
                refreshData();
            }, 30000);

            // Refresh on filter changes
            const filterForm = document.getElementById('filterForm');
            if (filterForm) {
                filterForm.addEventListener('change', function() {
                    refreshData();
                });
            }

            // Real-time search
            let searchTimeout;
            const searchFilter = document.getElementById('searchFilter');
            if (searchFilter) {
                searchFilter.addEventListener('input', function() {
                    clearTimeout(searchTimeout);
                    searchTimeout = setTimeout(() => {
                        refreshData();
                    }, 500);
                });
            }
        }

        function refreshData() {
            const form = document.getElementById('filterForm');
            if (!form) return;

            const formData = new FormData(form);
            const params = new URLSearchParams(formData);

            fetch(`?${params.toString()}`, {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                })
                .then(response => response.text())
                .then(html => {
                    // For simplicity, reload the page
                    // In a real application, you would update specific DOM elements
                    window.location.reload();
                })
                .catch(error => {
                    console.error('Error refreshing data:', error);
                });
        }

        // Export Functions
        function exportReport(type) {
            const form = document.getElementById('filterForm');
            const formData = new FormData(form);
            const params = new URLSearchParams(formData);

            window.open(`?export=${type}&${params.toString()}`, '_blank');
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
                XLSX.writeFile(wb, `${tableId}_report_${new Date().toISOString().split('T')[0]}.xlsx`);
            } catch (error) {
                console.error('Error exporting table:', error);
                alert('Error exporting table. Please try again.');
            }
        }

        function printTable(tableId) {
            const table = document.getElementById(tableId + 'Table');
            if (!table) {
                console.error('Table not found:', tableId + 'Table');
                return;
            }

            const win = window.open('', '_blank');
            win.document.write(`
                <html>
                    <head>
                        <title>Print ${tableId}</title>
                        <style>
                            body { font-family: Arial, sans-serif; margin: 20px; }
                            table { border-collapse: collapse; width: 100%; }
                            th, td { border: 1px solid #000; padding: 8px; text-align: left; }
                            th { background-color: #f2f2f2; }
                        </style>
                    </head>
                    <body>
                        <h2>${tableId.charAt(0).toUpperCase() + tableId.slice(1)} Report</h2>
                        ${table.outerHTML}
                    </body>
                </html>
            `);
            win.document.close();
            win.print();
        }

        // Enhanced PDF Export with jsPDF
        function exportToPDFAdvanced() {
            if (!window.jspdf) {
                console.error('jsPDF not loaded');
                return;
            }

            const {
                jsPDF
            } = window.jspdf;
            const doc = new jsPDF();

            doc.text('Employee Report', 20, 20);
            doc.autoTable({
                html: '#employeesTable',
                startY: 30,
                styles: {
                    fontSize: 8
                },
                headStyles: {
                    fillColor: [78, 115, 223]
                }
            });

            doc.save(`employee_report_${new Date().toISOString().split('T')[0]}.pdf`);
        }

        // Add loading state for filters
        const filterForm = document.getElementById('filterForm');
        if (filterForm) {
            filterForm.addEventListener('submit', function(e) {
                e.preventDefault();
                const submitBtn = document.getElementById('applyFilters');
                if (submitBtn) {
                    submitBtn.innerHTML = '<div class="spinner"></div> Applying...';
                    submitBtn.disabled = true;

                    // Submit form after a brief delay to show loading state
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
                    case 's':
                        e.preventDefault();
                        exportReport('csv');
                        break;
                }
            }
        });

        // Show keyboard shortcuts help
        console.log('Keyboard shortcuts: Ctrl+E (Excel), Ctrl+P (PDF), Ctrl+S (CSV)');
    </script>
</body>

</html>
<?php ob_end_flush(); ?>