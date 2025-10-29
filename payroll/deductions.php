<?php
// Start output buffering at the VERY beginning
ob_start();
session_start();
include '../includes/sidebar.php';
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

// Create database if it doesn't exist
$sql = "CREATE DATABASE IF NOT EXISTS $dbname";
if ($conn->query($sql) === TRUE) {
    $conn->select_db($dbname);

    // Check if salary_records table exists
    $table_exists = $conn->query("SHOW TABLES LIKE 'salary_records'");

    if ($table_exists->num_rows == 0) {
        // Create salary_records table with deduction columns
        $sql = "CREATE TABLE salary_records (
            id INT(6) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            employee_id INT(6) UNSIGNED NOT NULL,
            pay_period_start DATE NOT NULL,
            pay_period_end DATE NOT NULL,
            pay_type ENUM('Monthly', 'Hourly') NOT NULL,
            basic_pay DECIMAL(10,2) DEFAULT 0,
            hourly_rate DECIMAL(8,2) DEFAULT 0,
            hours_worked DECIMAL(5,2) DEFAULT 0,
            overtime_hours DECIMAL(5,2) DEFAULT 0,
            overtime_rate DECIMAL(8,2) DEFAULT 0,
            allowances DECIMAL(10,2) DEFAULT 0,
            gross_pay DECIMAL(10,2) DEFAULT 0,
            -- Philippine Statutory Deductions
            sss_deduction DECIMAL(10,2) DEFAULT 0,
            philhealth_deduction DECIMAL(10,2) DEFAULT 0,
            pagibig_deduction DECIMAL(10,2) DEFAULT 0,
            tax_deduction DECIMAL(10,2) DEFAULT 0,
            other_deductions DECIMAL(10,2) DEFAULT 0,
            total_deductions DECIMAL(10,2) DEFAULT 0,
            net_pay DECIMAL(10,2) DEFAULT 0,
            status ENUM('Pending', 'Paid', 'Processing') DEFAULT 'Pending',
            payment_date DATE NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )";

        if (!$conn->query($sql)) {
            echo "Error creating salary_records table: " . $conn->error;
        }
    } else {
        // Check if we need to alter the table to add new columns
        $result = $conn->query("DESCRIBE salary_records");
        $columns = [];
        while ($row = $result->fetch_assoc()) {
            $columns[] = $row['Field'];
        }

        // Add missing columns if they don't exist
        $missing_columns = [
            'sss_deduction' => "ALTER TABLE salary_records ADD COLUMN sss_deduction DECIMAL(10,2) DEFAULT 0 AFTER gross_pay",
            'philhealth_deduction' => "ALTER TABLE salary_records ADD COLUMN philhealth_deduction DECIMAL(10,2) DEFAULT 0 AFTER sss_deduction",
            'pagibig_deduction' => "ALTER TABLE salary_records ADD COLUMN pagibig_deduction DECIMAL(10,2) DEFAULT 0 AFTER philhealth_deduction",
            'tax_deduction' => "ALTER TABLE salary_records ADD COLUMN tax_deduction DECIMAL(10,2) DEFAULT 0 AFTER pagibig_deduction",
            'other_deductions' => "ALTER TABLE salary_records ADD COLUMN other_deductions DECIMAL(10,2) DEFAULT 0 AFTER tax_deduction",
            'total_deductions' => "ALTER TABLE salary_records ADD COLUMN total_deductions DECIMAL(10,2) DEFAULT 0 AFTER other_deductions"
        ];

        foreach ($missing_columns as $column => $alter_sql) {
            if (!in_array($column, $columns)) {
                $conn->query($alter_sql);
            }
        }
    }

    // Check if we have sample data to insert/update
    $result = $conn->query("SELECT COUNT(*) as total FROM salary_records");
    $row = $result->fetch_assoc();

    if ($row['total'] == 0) {
        // Insert sample salary data only if table is empty
        $sample_salaries = [
            // Monthly employees
            [1, '2024-01-01', '2024-01-31', 'Monthly', 85000, 0, 0, 15.5, 0, 5000, 0, 0, 0, 0, 0, 0, 0, 0, 'Paid', '2024-02-05'],
            [2, '2024-01-01', '2024-01-31', 'Monthly', 65000, 0, 0, 12.0, 0, 3000, 0, 0, 0, 0, 0, 0, 0, 0, 'Paid', '2024-02-05'],
            [3, '2024-01-01', '2024-01-31', 'Monthly', 35000, 0, 0, 20.0, 0, 2000, 0, 0, 0, 0, 0, 0, 0, 0, 'Paid', '2024-02-05'],
            [4, '2024-01-01', '2024-01-31', 'Monthly', 28000, 0, 0, 8.5, 0, 1500, 0, 0, 0, 0, 0, 0, 0, 0, 'Paid', '2024-02-05'],
            [9, '2024-01-01', '2024-01-31', 'Monthly', 15000, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 'Paid', '2024-02-05'], // Minimum wage example

            // Hourly employees
            [5, '2024-01-01', '2024-01-15', 'Hourly', 0, 250, 80, 10, 375, 1000, 0, 0, 0, 0, 0, 0, 0, 0, 'Paid', '2024-01-20'],
            [6, '2024-01-01', '2024-01-15', 'Hourly', 0, 280, 75, 5, 420, 1200, 0, 0, 0, 0, 0, 0, 0, 0, 'Paid', '2024-01-20'],
            [7, '2024-01-16', '2024-01-31', 'Hourly', 0, 250, 85, 15, 375, 1000, 0, 0, 0, 0, 0, 0, 0, 0, 'Processing', NULL],
            [8, '2024-01-16', '2024-01-31', 'Hourly', 0, 280, 80, 8, 420, 1200, 0, 0, 0, 0, 0, 0, 0, 0, 'Pending', NULL],
        ];

        // Calculate deductions and net pay for each record
        foreach ($sample_salaries as &$salary) {
            if ($salary[3] === 'Monthly') {
                // Monthly: basic pay + allowances
                $gross_pay = $salary[4] + $salary[9];
            } else {
                // Hourly: (hours * rate) + (overtime * overtime_rate) + allowances
                $regular_pay = $salary[5] * $salary[6];
                $overtime_pay = $salary[7] * $salary[8];
                $gross_pay = $regular_pay + $overtime_pay + $salary[9];
            }

            $salary[10] = $gross_pay; // gross pay

            // Calculate Philippine statutory deductions
            $deductions = calculatePhilippineDeductions($gross_pay);
            $salary[11] = $deductions['sss']; // SSS deduction
            $salary[12] = $deductions['philhealth']; // PhilHealth deduction
            $salary[13] = $deductions['pagibig']; // Pag-IBIG deduction
            $salary[14] = $deductions['tax']; // Tax deduction
            $salary[15] = 0; // Other deductions (manual)
            $salary[16] = $deductions['total']; // Total deductions
            $salary[17] = $gross_pay - $salary[16]; // Net pay
        }

        $stmt = $conn->prepare("INSERT INTO salary_records (employee_id, pay_period_start, pay_period_end, pay_type, basic_pay, hourly_rate, hours_worked, overtime_hours, overtime_rate, allowances, gross_pay, sss_deduction, philhealth_deduction, pagibig_deduction, tax_deduction, other_deductions, total_deductions, net_pay, status, payment_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

        foreach ($sample_salaries as $data) {
            $stmt->bind_param("isssddddddddddddddss", $data[0], $data[1], $data[2], $data[3], $data[4], $data[5], $data[6], $data[7], $data[8], $data[9], $data[10], $data[11], $data[12], $data[13], $data[14], $data[15], $data[16], $data[17], $data[18], $data[19]);
            $stmt->execute();
        }

        $stmt->close();
    } else {
        // Update existing records with correct deductions if needed
        $result = $conn->query("SELECT id, gross_pay, sss_deduction FROM salary_records LIMIT 1");
        $row = $result->fetch_assoc();

        // If deductions are zero but gross pay exists, recalculate
        if ($row && $row['gross_pay'] > 0 && $row['sss_deduction'] == 0) {
            $records = $conn->query("SELECT id, gross_pay FROM salary_records");
            while ($record = $records->fetch_assoc()) {
                $deductions = calculatePhilippineDeductions($record['gross_pay']);
                $total_deductions = $deductions['total'];
                $net_pay = $record['gross_pay'] - $total_deductions;

                $update_stmt = $conn->prepare("UPDATE salary_records SET sss_deduction = ?, philhealth_deduction = ?, pagibig_deduction = ?, tax_deduction = ?, total_deductions = ?, net_pay = ? WHERE id = ?");
                $update_stmt->bind_param("dddddds", $deductions['sss'], $deductions['philhealth'], $deductions['pagibig'], $deductions['tax'], $total_deductions, $net_pay, $record['id']);
                $update_stmt->execute();
                $update_stmt->close();
            }
        }
    }
}

// CORRECTED Philippine Statutory Deductions Calculator
function calculatePhilippineDeductions($grossPay)
{
    $deductions = [
        'sss' => 0,
        'philhealth' => 0,
        'pagibig' => 0,
        'tax' => 0,
        'total' => 0
    ];

    // 1. SSS Contribution (2024 rates)
    // Based on Monthly Salary Credit (MSC) brackets
    // For simplicity, we'll use the minimum MSC of ₱5,000 for salaries up to ₱5,000
    // Employee contribution is 4.5% of MSC
    if ($grossPay <= 5000) {
        $deductions['sss'] = 5000 * 0.045; // ₱225 for minimum MSC
    } else if ($grossPay <= 10000) {
        $deductions['sss'] = 10000 * 0.045; // ₱450
    } else {
        // Cap at maximum MSC of ₱30,000 for higher salaries
        $deductions['sss'] = min(30000, $grossPay) * 0.045;
    }

    // 2. PhilHealth Contribution (2024 rates)
    // 5% of monthly basic salary, shared 50/50 by employee and employer
    // Employee share is 2.5% of gross pay
    $deductions['philhealth'] = $grossPay * 0.025; // 2.5%

    // 3. Pag-IBIG Contribution (2024 rates)
    // 2% of monthly basic salary, but capped at ₱200 maximum employee contribution
    $deductions['pagibig'] = min($grossPay * 0.02, 200); // 2% capped at ₱200

    // 4. Tax Calculation (Simplified TRAIN Law)
    // Annualize the monthly salary first
    $annualSalary = $grossPay * 12;

    // Tax exempt threshold: ₱250,000 annually
    $taxableIncome = max(0, $annualSalary - 250000);

    if ($taxableIncome <= 0) {
        $deductions['tax'] = 0;
    } else if ($taxableIncome <= 400000) {
        $deductions['tax'] = ($taxableIncome * 0.20) / 12; // 20% tax rate
    } else if ($taxableIncome <= 800000) {
        $deductions['tax'] = (30000 + ($taxableIncome - 400000) * 0.25) / 12; // 25% tax rate
    } else if ($taxableIncome <= 2000000) {
        $deductions['tax'] = (130000 + ($taxableIncome - 800000) * 0.30) / 12; // 30% tax rate
    } else if ($taxableIncome <= 8000000) {
        $deductions['tax'] = (490000 + ($taxableIncome - 2000000) * 0.32) / 12; // 32% tax rate
    } else {
        $deductions['tax'] = (2410000 + ($taxableIncome - 8000000) * 0.35) / 12; // 35% tax rate
    }

    $deductions['total'] = $deductions['sss'] + $deductions['philhealth'] + $deductions['pagibig'] + $deductions['tax'];

    return $deductions;
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_salary'])) {
        // Add new salary record
        $employee_id = $_POST['employee_id'];
        $pay_period_start = $_POST['pay_period_start'];
        $pay_period_end = $_POST['pay_period_end'];
        $pay_type = $_POST['pay_type'];
        $basic_pay = $_POST['basic_pay'] ?? 0;
        $hourly_rate = $_POST['hourly_rate'] ?? 0;
        $hours_worked = $_POST['hours_worked'] ?? 0;
        $overtime_hours = $_POST['overtime_hours'] ?? 0;
        $overtime_rate = $_POST['overtime_rate'] ?? 0;
        $allowances = $_POST['allowances'] ?? 0;
        $other_deductions = $_POST['other_deductions'] ?? 0;
        $status = $_POST['status'] ?? 'Pending';

        // Calculate gross pay
        if ($pay_type === 'Monthly') {
            $gross_pay = $basic_pay + $allowances;
        } else {
            $regular_pay = $hourly_rate * $hours_worked;
            $overtime_pay = $overtime_hours * $overtime_rate;
            $gross_pay = $regular_pay + $overtime_pay + $allowances;
        }

        // Calculate Philippine statutory deductions
        $deductions = calculatePhilippineDeductions($gross_pay);
        $total_deductions = $deductions['total'] + $other_deductions;
        $net_pay = $gross_pay - $total_deductions;

        $stmt = $conn->prepare("INSERT INTO salary_records (employee_id, pay_period_start, pay_period_end, pay_type, basic_pay, hourly_rate, hours_worked, overtime_hours, overtime_rate, allowances, gross_pay, sss_deduction, philhealth_deduction, pagibig_deduction, tax_deduction, other_deductions, total_deductions, net_pay, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("isssddddddddddddddd", $employee_id, $pay_period_start, $pay_period_end, $pay_type, $basic_pay, $hourly_rate, $hours_worked, $overtime_hours, $overtime_rate, $allowances, $gross_pay, $deductions['sss'], $deductions['philhealth'], $deductions['pagibig'], $deductions['tax'], $other_deductions, $total_deductions, $net_pay, $status);

        if ($stmt->execute()) {
            $success_message = "Salary record added successfully!";
        } else {
            $error_message = "Error adding salary record: " . $stmt->error;
        }
        $stmt->close();
    } elseif (isset($_POST['update_salary'])) {
        // Update salary record
        $id = $_POST['record_id'];
        $pay_type = $_POST['pay_type'];
        $basic_pay = $_POST['basic_pay'] ?? 0;
        $hourly_rate = $_POST['hourly_rate'] ?? 0;
        $hours_worked = $_POST['hours_worked'] ?? 0;
        $overtime_hours = $_POST['overtime_hours'] ?? 0;
        $overtime_rate = $_POST['overtime_rate'] ?? 0;
        $allowances = $_POST['allowances'] ?? 0;
        $other_deductions = $_POST['other_deductions'] ?? 0;
        $status = $_POST['status'];

        // Calculate gross pay
        if ($pay_type === 'Monthly') {
            $gross_pay = $basic_pay + $allowances;
        } else {
            $regular_pay = $hourly_rate * $hours_worked;
            $overtime_pay = $overtime_hours * $overtime_rate;
            $gross_pay = $regular_pay + $overtime_pay + $allowances;
        }

        // Calculate Philippine statutory deductions
        $deductions = calculatePhilippineDeductions($gross_pay);
        $total_deductions = $deductions['total'] + $other_deductions;
        $net_pay = $gross_pay - $total_deductions;

        $stmt = $conn->prepare("UPDATE salary_records SET pay_type=?, basic_pay=?, hourly_rate=?, hours_worked=?, overtime_hours=?, overtime_rate=?, allowances=?, gross_pay=?, sss_deduction=?, philhealth_deduction=?, pagibig_deduction=?, tax_deduction=?, other_deductions=?, total_deductions=?, net_pay=?, status=? WHERE id=?");
        $stmt->bind_param("sdddddddddddddddsi", $pay_type, $basic_pay, $hourly_rate, $hours_worked, $overtime_hours, $overtime_rate, $allowances, $gross_pay, $deductions['sss'], $deductions['philhealth'], $deductions['pagibig'], $deductions['tax'], $other_deductions, $total_deductions, $net_pay, $status, $id);

        if ($stmt->execute()) {
            $success_message = "Salary record updated successfully!";
        } else {
            $error_message = "Error updating salary record: " . $stmt->error;
        }
        $stmt->close();
    } elseif (isset($_POST['delete_salary'])) {
        // Delete salary record
        $id = $_POST['record_id'];

        $stmt = $conn->prepare("DELETE FROM salary_records WHERE id=?");
        $stmt->bind_param("i", $id);

        if ($stmt->execute()) {
            $success_message = "Salary record deleted successfully!";
        } else {
            $error_message = "Error deleting salary record: " . $stmt->error;
        }
        $stmt->close();
    }
}

// Handle export requests
if (isset($_GET['export'])) {
    $export_type = $_GET['export'];

    if ($export_type === 'excel') {
        exportToExcel($conn);
        exit;
    } elseif ($export_type === 'pdf') {
        exportToPDF($conn);
        exit;
    }
}

// Fetch employee data for dropdown
$employees = $conn->query("SELECT id, name, department FROM employees ORDER BY name");

// Fetch salary records with employee names
$salary_records = $conn->query("
    SELECT sr.*, e.name as employee_name, e.department 
    FROM salary_records sr 
    JOIN employees e ON sr.employee_id = e.id 
    ORDER BY sr.pay_period_start DESC, sr.created_at DESC
");

// Calculate payroll statistics
$total_payroll = $conn->query("SELECT SUM(net_pay) as total FROM salary_records WHERE status = 'Paid'")->fetch_assoc()['total'];
$pending_payments = $conn->query("SELECT COUNT(*) as count FROM salary_records WHERE status = 'Pending'")->fetch_assoc()['count'];
$avg_salary = $conn->query("SELECT AVG(net_pay) as avg FROM salary_records WHERE status = 'Paid'")->fetch_assoc()['avg'];

// Monthly payroll data for chart
$monthly_payroll = $conn->query("
    SELECT YEAR(pay_period_start) as year, MONTH(pay_period_start) as month, SUM(net_pay) as total 
    FROM salary_records 
    WHERE status = 'Paid' 
    GROUP BY YEAR(pay_period_start), MONTH(pay_period_start) 
    ORDER BY year, month
");

// Export functions
function exportToExcel($conn)
{
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment;filename="salary_records_' . date('Y-m-d') . '.xls"');
    header('Cache-Control: max-age=0');

    $data = $conn->query("
        SELECT sr.*, e.name as employee_name, e.department 
        FROM salary_records sr 
        JOIN employees e ON sr.employee_id = e.id 
        ORDER BY sr.pay_period_start DESC
    ");

    echo "<table border='1'>";
    echo "<tr>
            <th>Employee</th>
            <th>Department</th>
            <th>Pay Period</th>
            <th>Pay Type</th>
            <th>Gross Pay</th>
            <th>SSS</th>
            <th>PhilHealth</th>
            <th>Pag-IBIG</th>
            <th>Tax</th>
            <th>Other Deductions</th>
            <th>Total Deductions</th>
            <th>Net Pay</th>
            <th>Status</th>
          </tr>";

    while ($row = $data->fetch_assoc()) {
        $pay_period = date('M j', strtotime($row['pay_period_start'])) . ' - ' . date('M j, Y', strtotime($row['pay_period_end']));

        echo "<tr>
                <td>{$row['employee_name']}</td>
                <td>{$row['department']}</td>
                <td>{$pay_period}</td>
                <td>{$row['pay_type']}</td>
                <td>₱" . number_format($row['gross_pay'], 2) . "</td>
                <td>₱" . number_format($row['sss_deduction'], 2) . "</td>
                <td>₱" . number_format($row['philhealth_deduction'], 2) . "</td>
                <td>₱" . number_format($row['pagibig_deduction'], 2) . "</td>
                <td>₱" . number_format($row['tax_deduction'], 2) . "</td>
                <td>₱" . number_format($row['other_deductions'], 2) . "</td>
                <td>₱" . number_format($row['total_deductions'], 2) . "</td>
                <td>₱" . number_format($row['net_pay'], 2) . "</td>
                <td>{$row['status']}</td>
              </tr>";
    }
    echo "</table>";
    exit;
}

function exportToPDF($conn)
{
    // Simple PDF export implementation
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment;filename="salary_records_' . date('Y-m-d') . '.pdf"');

    $data = $conn->query("
        SELECT sr.*, e.name as employee_name, e.department 
        FROM salary_records sr 
        JOIN employees e ON sr.employee_id = e.id 
        ORDER BY sr.pay_period_start DESC
    ");

    // Simple HTML-based PDF (in real implementation, use TCPDF or similar)
    echo "<html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; }
            table { width: 100%; border-collapse: collapse; }
            th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
            th { background-color: #f2f2f2; }
        </style>
    </head>
    <body>
        <h2>Salary Records Report</h2>
        <p>Generated on: " . date('F j, Y') . "</p>
        <table>
            <tr>
                <th>Employee</th>
                <th>Department</th>
                <th>Pay Period</th>
                <th>Gross Pay</th>
                <th>Deductions</th>
                <th>Net Pay</th>
                <th>Status</th>
            </tr>";

    while ($row = $data->fetch_assoc()) {
        $pay_period = date('M j', strtotime($row['pay_period_start'])) . ' - ' . date('M j, Y', strtotime($row['pay_period_end']));

        echo "<tr>
                <td>{$row['employee_name']}</td>
                <td>{$row['department']}</td>
                <td>{$pay_period}</td>
                <td>₱" . number_format($row['gross_pay'], 2) . "</td>
                <td>₱" . number_format($row['total_deductions'], 2) . "</td>
                <td>₱" . number_format($row['net_pay'], 2) . "</td>
                <td>{$row['status']}</td>
              </tr>";
    }

    echo "</table>
    </body>
    </html>";
    exit;
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Salary Records | HR System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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

        .btn-info {
            background: var(--info-color);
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

        .status-pending {
            background: #fff3cd;
            color: #856404;
        }

        body.dark-mode .status-pending {
            background: #744210;
            color: #fbd38d;
        }

        .status-paid {
            background: #d4edda;
            color: #155724;
        }

        body.dark-mode .status-paid {
            background: #22543d;
            color: #9ae6b4;
        }

        .status-processing {
            background: #cce7ff;
            color: #004085;
        }

        body.dark-mode .status-processing {
            background: #2c5282;
            color: #90cdf4;
        }

        /* Currency formatting */
        .currency {
            font-family: 'Courier New', monospace;
            font-weight: 600;
        }

        /* Modal Styles */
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
            width: 90%;
            max-width: 800px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: var(--shadow);
        }

        body.dark-mode .modal-content {
            background: var(--dark-card);
        }

        .modal-header {
            padding: 1.5rem;
            border-bottom: 1px solid #e3e6f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        body.dark-mode .modal-header {
            border-bottom: 1px solid #4a5568;
        }

        .modal-title {
            font-size: 1.25rem;
            font-weight: 600;
        }

        .modal-close {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: #6c757d;
        }

        .modal-body {
            padding: 1.5rem;
        }

        .modal-footer {
            padding: 1rem 1.5rem;
            border-top: 1px solid #e3e6f0;
            display: flex;
            justify-content: flex-end;
            gap: 0.5rem;
        }

        body.dark-mode .modal-footer {
            border-top: 1px solid #4a5568;
        }

        /* Form Styles */
        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 1rem;
        }

        /* Pay Type Specific Fields */
        .pay-type-fields {
            display: none;
            margin-bottom: 1rem;
            padding: 1rem;
            background: #f8f9fc;
            border-radius: var(--border-radius);
        }

        body.dark-mode .pay-type-fields {
            background: #2d3748;
        }

        /* View Modal Styles */
        .salary-details {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
        }

        .detail-section {
            margin-bottom: 1.5rem;
        }

        .detail-section h4 {
            margin-bottom: 0.5rem;
            color: var(--primary-color);
            border-bottom: 1px solid #e3e6f0;
            padding-bottom: 0.5rem;
        }

        body.dark-mode .detail-section h4 {
            border-bottom: 1px solid #4a5568;
        }

        .detail-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.5rem;
            padding: 0.5rem 0;
            border-bottom: 1px dashed #e3e6f0;
        }

        body.dark-mode .detail-item {
            border-bottom: 1px dashed #4a5568;
        }

        .detail-label {
            font-weight: 600;
            color: #6c757d;
        }

        body.dark-mode .detail-label {
            color: #a0aec0;
        }

        .detail-value {
            font-weight: 500;
        }

        .calculation-breakdown {
            background: #f8f9fc;
            padding: 1rem;
            border-radius: var(--border-radius);
            margin-top: 1rem;
        }

        body.dark-mode .calculation-breakdown {
            background: #2d3748;
        }

        /* Deduction breakdown */
        .deduction-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.25rem;
            padding: 0.25rem 0;
        }

        .deduction-label {
            font-weight: 500;
        }

        .deduction-value {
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

            .form-row {
                grid-template-columns: 1fr;
            }

            .salary-details {
                grid-template-columns: 1fr;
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
        }

        /* Alert Messages */
        .alert {
            padding: 1rem;
            border-radius: var(--border-radius);
            margin: 1rem 1.5rem;
        }

        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        body.dark-mode .alert-success {
            background: #22543d;
            color: #9ae6b4;
            border-color: #2d5a42;
        }

        .alert-danger {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        body.dark-mode .alert-danger {
            background: #742a2a;
            color: #feb2b2;
            border-color: #823434;
        }

        /* Action buttons */
        .action-buttons {
            display: flex;
            gap: 0.25rem;
            flex-wrap: wrap;
        }

        .btn-xs {
            padding: 0.25rem 0.5rem;
            font-size: 0.8rem;
        }

        /* Deduction highlights */
        .deduction-highlight {
            background: #fff3cd;
            padding: 0.5rem;
            border-radius: 4px;
            margin: 0.5rem 0;
        }

        body.dark-mode .deduction-highlight {
            background: #744210;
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
                    <i class="fas fa-money-bill-wave"></i> Employee Salary Records
                </h1>
                <p class="page-subtitle">Manage employee salaries with automatic Philippine statutory deductions</p>
            </div>

            <!-- Alert Messages -->
            <?php if (isset($success_message)): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> <?php echo $success_message; ?>
                </div>
            <?php endif; ?>

            <?php if (isset($error_message)): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error_message; ?>
                </div>
            <?php endif; ?>

            <!-- Payroll Statistics -->
            <div class="reports-grid">
                <div class="report-card">
                    <div class="report-card-header">
                        <h3 class="report-card-title">Payroll Overview</h3>
                    </div>
                    <div class="stat-grid">
                        <div class="stat-item">
                            <div class="stat-value currency">₱<?php echo number_format($total_payroll ?? 0, 0); ?></div>
                            <div class="stat-label">Total Paid</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-value"><?php echo $pending_payments ?? 0; ?></div>
                            <div class="stat-label">Pending Payments</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-value currency">₱<?php echo number_format($avg_salary ?? 0, 0); ?></div>
                            <div class="stat-label">Average Salary</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-value"><?php echo $salary_records->num_rows ?? 0; ?></div>
                            <div class="stat-label">Total Records</div>
                        </div>
                    </div>
                </div>

                <div class="report-card">
                    <div class="report-card-header">
                        <h3 class="report-card-title">Payroll Trends</h3>
                    </div>
                    <div class="chart-container">
                        <canvas id="payrollChart"></canvas>
                    </div>
                </div>

                <div class="report-card">
                    <div class="report-card-header">
                        <h3 class="report-card-title">Deductions Breakdown</h3>
                    </div>
                    <div class="chart-container">
                        <canvas id="deductionsChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Filters Section -->
            <div class="filters-container">
                <div class="filters-header">
                    <h3 class="filters-title">
                        <i class="fas fa-filter"></i> Salary Records Filter
                    </h3>
                    <button type="button" class="btn btn-primary" onclick="openAddModal()">
                        <i class="fas fa-plus"></i> Add Salary Record
                    </button>
                </div>
                <form method="GET" action="" class="filters-form" id="filterForm">
                    <div class="form-group">
                        <label class="form-label">Employee</label>
                        <select class="form-select" name="employee" id="employeeFilter">
                            <option value="all">All Employees</option>
                            <?php
                            if ($employees) {
                                $employees->data_seek(0);
                                while ($row = $employees->fetch_assoc()) {
                                    echo "<option value='{$row['id']}'>{$row['name']} - {$row['department']}</option>";
                                }
                            }
                            ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Pay Type</label>
                        <select class="form-select" name="pay_type" id="payTypeFilter">
                            <option value="all">All Types</option>
                            <option value="Monthly">Monthly</option>
                            <option value="Hourly">Hourly</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Status</label>
                        <select class="form-select" name="status" id="statusFilter">
                            <option value="all">All Statuses</option>
                            <option value="Pending">Pending</option>
                            <option value="Paid">Paid</option>
                            <option value="Processing">Processing</option>
                        </select>
                    </div>

                    <div class="filter-actions">
                        <button type="submit" class="btn btn-primary" id="applyFilters">
                            <i class="fas fa-filter"></i> Apply Filters
                        </button>
                        <a href="?" class="btn btn-secondary">
                            <i class="fas fa-times"></i> Clear
                        </a>
                        <button type="button" class="btn btn-success" onclick="exportSalaryData('excel')">
                            <i class="fas fa-file-excel"></i> Export Excel
                        </button>
                        <button type="button" class="btn btn-danger" onclick="exportSalaryData('pdf')">
                            <i class="fas fa-file-pdf"></i> Export PDF
                        </button>
                    </div>
                </form>
            </div>

            <!-- Salary Records Table -->
            <div class="table-container">
                <div class="report-card">
                    <div class="report-card-header">
                        <h3 class="report-card-title">Salary Records</h3>
                        <div class="report-card-actions">
                            <span class="data-indicator"><?php echo $salary_records->num_rows; ?> Records</span>
                        </div>
                    </div>
                    <table class="data-table" id="salaryTable">
                        <thead>
                            <tr>
                                <th>Employee</th>
                                <th>Pay Period</th>
                                <th>Pay Type</th>
                                <th>Gross Pay</th>
                                <th>SSS</th>
                                <th>PhilHealth</th>
                                <th>Pag-IBIG</th>
                                <th>Tax</th>
                                <th>Total Deductions</th>
                                <th>Net Pay</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            if ($salary_records && $salary_records->num_rows > 0) {
                                $salary_records->data_seek(0);
                                while ($row = $salary_records->fetch_assoc()) {
                                    $pay_period = date('M j', strtotime($row['pay_period_start'])) . ' - ' . date('M j, Y', strtotime($row['pay_period_end']));

                                    echo "<tr>
                                        <td><strong>{$row['employee_name']}</strong><br><small>{$row['department']}</small></td>
                                        <td>{$pay_period}</td>
                                        <td>{$row['pay_type']}</td>
                                        <td class='currency'>₱" . number_format($row['gross_pay'], 0) . "</td>
                                        <td class='currency'>₱" . number_format($row['sss_deduction'] ?? 0, 0) . "</td>
                                        <td class='currency'>₱" . number_format($row['philhealth_deduction'] ?? 0, 0) . "</td>
                                        <td class='currency'>₱" . number_format($row['pagibig_deduction'] ?? 0, 0) . "</td>
                                        <td class='currency'>₱" . number_format($row['tax_deduction'] ?? 0, 0) . "</td>
                                        <td class='currency'>₱" . number_format($row['total_deductions'] ?? 0, 0) . "</td>
                                        <td class='currency'><strong>₱" . number_format($row['net_pay'], 0) . "</strong></td>
                                        <td><span class='status-badge status-{$row['status']}'>{$row['status']}</span></td>
                                        <td>
                                            <div class='action-buttons'>
                                                <button class='btn btn-xs btn-info' onclick='viewSalaryRecord({$row['id']})' title='View'>
                                                    <i class='fas fa-eye'></i>
                                                </button>
                                                <button class='btn btn-xs btn-primary' onclick='openEditModal({$row['id']})' title='Edit'>
                                                    <i class='fas fa-edit'></i>
                                                </button>
                                                <button class='btn btn-xs btn-danger' onclick='confirmDelete({$row['id']})' title='Delete'>
                                                    <i class='fas fa-trash'></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>";
                                }
                            } else {
                                echo "<tr><td colspan='12' style='text-align: center; padding: 2rem;'>No salary records found</td></tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Add/Edit Salary Modal -->
    <div class="modal" id="salaryModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title" id="modalTitle">Add Salary Record</h3>
                <button type="button" class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            <form method="POST" id="salaryForm">
                <div class="modal-body">
                    <input type="hidden" name="record_id" id="recordId">

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Employee</label>
                            <select class="form-select" name="employee_id" id="employeeId" required>
                                <option value="">Select Employee</option>
                                <?php
                                if ($employees) {
                                    $employees->data_seek(0);
                                    while ($row = $employees->fetch_assoc()) {
                                        echo "<option value='{$row['id']}'>{$row['name']} - {$row['department']}</option>";
                                    }
                                }
                                ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Pay Type</label>
                            <select class="form-select" name="pay_type" id="payType" required onchange="togglePayTypeFields()">
                                <option value="">Select Pay Type</option>
                                <option value="Monthly">Monthly</option>
                                <option value="Hourly">Hourly</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Pay Period Start</label>
                            <input type="date" class="form-input" name="pay_period_start" id="payPeriodStart" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Pay Period End</label>
                            <input type="date" class="form-input" name="pay_period_end" id="payPeriodEnd" required>
                        </div>
                    </div>

                    <!-- Monthly Pay Fields -->
                    <div class="pay-type-fields" id="monthlyFields">
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">Basic Pay (₱)</label>
                                <input type="number" class="form-input" name="basic_pay" id="basicPay" step="0.01" min="0" placeholder="0.00" oninput="calculateDeductions()">
                            </div>
                        </div>
                    </div>

                    <!-- Hourly Pay Fields -->
                    <div class="pay-type-fields" id="hourlyFields">
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">Hourly Rate (₱)</label>
                                <input type="number" class="form-input" name="hourly_rate" id="hourlyRate" step="0.01" min="0" placeholder="0.00" oninput="calculateDeductions()">
                            </div>

                            <div class="form-group">
                                <label class="form-label">Hours Worked</label>
                                <input type="number" class="form-input" name="hours_worked" id="hoursWorked" step="0.1" min="0" placeholder="0.0" oninput="calculateDeductions()">
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">Overtime Hours</label>
                                <input type="number" class="form-input" name="overtime_hours" id="overtimeHours" step="0.1" min="0" placeholder="0.0" oninput="calculateDeductions()">
                            </div>

                            <div class="form-group">
                                <label class="form-label">Overtime Rate (₱)</label>
                                <input type="number" class="form-input" name="overtime_rate" id="overtimeRate" step="0.01" min="0" placeholder="0.00" oninput="calculateDeductions()">
                            </div>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Allowances (₱)</label>
                            <input type="number" class="form-input" name="allowances" id="allowances" step="0.01" min="0" value="0" placeholder="0.00" oninput="calculateDeductions()">
                        </div>

                        <div class="form-group">
                            <label class="form-label">Other Deductions (₱)</label>
                            <input type="number" class="form-input" name="other_deductions" id="otherDeductions" step="0.01" min="0" value="0" placeholder="0.00" oninput="calculateDeductions()">
                        </div>
                    </div>

                    <!-- Automatic Deductions Preview -->
                    <div class="deduction-highlight" id="deductionPreview" style="display: none;">
                        <h4>Automatic Philippine Deductions</h4>
                        <div class="deduction-item">
                            <span class="deduction-label">SSS (4.5% of MSC):</span>
                            <span class="deduction-value currency" id="previewSSS">₱0.00</span>
                        </div>
                        <div class="deduction-item">
                            <span class="deduction-label">PhilHealth (2.5%):</span>
                            <span class="deduction-value currency" id="previewPhilHealth">₱0.00</span>
                        </div>
                        <div class="deduction-item">
                            <span class="deduction-label">Pag-IBIG (2%, max ₱200):</span>
                            <span class="deduction-value currency" id="previewPagIBIG">₱0.00</span>
                        </div>
                        <div class="deduction-item">
                            <span class="deduction-label">Tax (TRAIN Law):</span>
                            <span class="deduction-value currency" id="previewTax">₱0.00</span>
                        </div>
                        <div class="deduction-item" style="border-top: 1px solid #ccc; margin-top: 0.5rem; padding-top: 0.5rem;">
                            <span class="deduction-label"><strong>Total Deductions:</strong></span>
                            <span class="deduction-value currency"><strong id="previewTotalDeductions">₱0.00</strong></span>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Status</label>
                            <select class="form-select" name="status" id="status" required>
                                <option value="Pending">Pending</option>
                                <option value="Processing">Processing</option>
                                <option value="Paid">Paid</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Calculated Net Pay</label>
                            <input type="text" class="form-input" id="calculatedNetPay" readonly placeholder="Will be calculated automatically">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary" name="add_salary" id="submitBtn">Add Record</button>
                </div>
            </form>
        </div>
    </div>

    <!-- View Salary Record Modal -->
    <div class="modal" id="viewModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Salary Record Details</h3>
                <button type="button" class="modal-close" onclick="closeViewModal()">&times;</button>
            </div>
            <div class="modal-body" id="viewModalBody">
                <!-- Content will be populated by JavaScript -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeViewModal()">Close</button>
                <button type="button" class="btn btn-primary" onclick="printSalaryRecord()">
                    <i class="fas fa-print"></i> Print
                </button>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal" id="deleteModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Confirm Delete</h3>
                <button type="button" class="modal-close" onclick="closeDeleteModal()">&times;</button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to delete this salary record? This action cannot be undone.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeDeleteModal()">Cancel</button>
                <form method="POST" id="deleteForm" style="margin: 0;">
                    <input type="hidden" name="record_id" id="deleteRecordId">
                    <button type="submit" class="btn btn-danger" name="delete_salary">Delete Record</button>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Initialize Charts
        document.addEventListener('DOMContentLoaded', function() {
            initializeCharts();
            setupEventListeners();
        });

        function initializeCharts() {
            // Payroll Trends Chart
            const payrollCtx = document.getElementById('payrollChart').getContext('2d');
            if (payrollCtx) {
                const payrollData = [
                    <?php
                    if ($monthly_payroll && $monthly_payroll->num_rows > 0) {
                        $monthly_payroll->data_seek(0);
                        $payroll_data = [];
                        while ($row = $monthly_payroll->fetch_assoc()) {
                            $payroll_data[] = $row['total'];
                        }
                        echo implode(', ', $payroll_data);
                    } else {
                        echo "0,0,0,0,0,0";
                    }
                    ?>
                ];

                const payrollLabels = [
                    <?php
                    if ($monthly_payroll && $monthly_payroll->num_rows > 0) {
                        $monthly_payroll->data_seek(0);
                        $labels = [];
                        while ($row = $monthly_payroll->fetch_assoc()) {
                            $monthName = date('M Y', mktime(0, 0, 0, $row['month'], 1, $row['year']));
                            $labels[] = "'" . $monthName . "'";
                        }
                        echo implode(', ', $labels);
                    } else {
                        echo "'Jan 2024','Feb 2024','Mar 2024','Apr 2024','May 2024','Jun 2024'";
                    }
                    ?>
                ];

                window.payrollChart = new Chart(payrollCtx, {
                    type: 'line',
                    data: {
                        labels: payrollLabels,
                        datasets: [{
                            label: 'Monthly Payroll (₱)',
                            data: payrollData,
                            borderColor: '#4e73df',
                            backgroundColor: 'rgba(78, 115, 223, 0.1)',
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

            // Deductions Breakdown Chart
            const deductionsCtx = document.getElementById('deductionsChart').getContext('2d');
            if (deductionsCtx) {
                // Calculate total deductions by type
                const deductionTotals = {
                    sss: 0,
                    philhealth: 0,
                    pagibig: 0,
                    tax: 0
                };

                <?php
                if ($salary_records && $salary_records->num_rows > 0) {
                    $salary_records->data_seek(0);
                    while ($row = $salary_records->fetch_assoc()) {
                        // Use null coalescing to handle missing keys
                        echo "deductionTotals.sss += " . ($row['sss_deduction'] ?? 0) . ";";
                        echo "deductionTotals.philhealth += " . ($row['philhealth_deduction'] ?? 0) . ";";
                        echo "deductionTotals.pagibig += " . ($row['pagibig_deduction'] ?? 0) . ";";
                        echo "deductionTotals.tax += " . ($row['tax_deduction'] ?? 0) . ";";
                    }
                }
                ?>

                window.deductionsChart = new Chart(deductionsCtx, {
                    type: 'pie',
                    data: {
                        labels: ['SSS', 'PhilHealth', 'Pag-IBIG', 'Tax'],
                        datasets: [{
                            data: [
                                deductionTotals.sss,
                                deductionTotals.philhealth,
                                deductionTotals.pagibig,
                                deductionTotals.tax
                            ],
                            backgroundColor: ['#4e73df', '#1cc88a', '#f6c23e', '#e74a3b']
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'bottom'
                            },
                            tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        return context.label + ': ₱' + context.raw.toLocaleString();
                                    }
                                }
                            }
                        }
                    }
                });
            }
        }

        function setupEventListeners() {
            // Add event listeners for real-time calculation
            const inputs = ['basicPay', 'hourlyRate', 'hoursWorked', 'overtimeHours', 'overtimeRate', 'allowances', 'otherDeductions'];
            inputs.forEach(id => {
                const element = document.getElementById(id);
                if (element) {
                    element.addEventListener('input', calculateDeductions);
                }
            });

            // Pay type change listener
            const payType = document.getElementById('payType');
            if (payType) {
                payType.addEventListener('change', calculateDeductions);
            }
        }

        function togglePayTypeFields() {
            const payType = document.getElementById('payType').value;
            const monthlyFields = document.getElementById('monthlyFields');
            const hourlyFields = document.getElementById('hourlyFields');

            if (payType === 'Monthly') {
                monthlyFields.style.display = 'block';
                hourlyFields.style.display = 'none';
            } else if (payType === 'Hourly') {
                monthlyFields.style.display = 'none';
                hourlyFields.style.display = 'block';
            } else {
                monthlyFields.style.display = 'none';
                hourlyFields.style.display = 'none';
            }

            calculateDeductions();
        }

        // CORRECTED Philippine Statutory Deductions Calculator (JavaScript version)
        function calculatePhilippineDeductions(grossPay) {
            const deductions = {
                sss: 0,
                philhealth: 0,
                pagibig: 0,
                tax: 0,
                total: 0
            };

            // 1. SSS Contribution (2024 rates)
            // Based on Monthly Salary Credit (MSC) brackets
            if (grossPay <= 5000) {
                deductions.sss = 5000 * 0.045; // ₱225 for minimum MSC
            } else if (grossPay <= 10000) {
                deductions.sss = 10000 * 0.045; // ₱450
            } else {
                // Cap at maximum MSC of ₱30,000 for higher salaries
                deductions.sss = Math.min(30000, grossPay) * 0.045;
            }

            // 2. PhilHealth Contribution (2024 rates)
            // 5% of monthly basic salary, shared 50/50 by employee and employer
            // Employee share is 2.5% of gross pay
            deductions.philhealth = grossPay * 0.025; // 2.5%

            // 3. Pag-IBIG Contribution (2024 rates)
            // 2% of monthly basic salary, but capped at ₱200 maximum employee contribution
            deductions.pagibig = Math.min(grossPay * 0.02, 200); // 2% capped at ₱200

            // 4. Tax Calculation (Simplified TRAIN Law)
            // Annualize the monthly salary first
            const annualSalary = grossPay * 12;

            // Tax exempt threshold: ₱250,000 annually
            const taxableIncome = Math.max(0, annualSalary - 250000);

            if (taxableIncome <= 0) {
                deductions.tax = 0;
            } else if (taxableIncome <= 400000) {
                deductions.tax = (taxableIncome * 0.20) / 12; // 20% tax rate
            } else if (taxableIncome <= 800000) {
                deductions.tax = (30000 + (taxableIncome - 400000) * 0.25) / 12; // 25% tax rate
            } else if (taxableIncome <= 2000000) {
                deductions.tax = (130000 + (taxableIncome - 800000) * 0.30) / 12; // 30% tax rate
            } else if (taxableIncome <= 8000000) {
                deductions.tax = (490000 + (taxableIncome - 2000000) * 0.32) / 12; // 32% tax rate
            } else {
                deductions.tax = (2410000 + (taxableIncome - 8000000) * 0.35) / 12; // 35% tax rate
            }

            deductions.total = deductions.sss + deductions.philhealth + deductions.pagibig + deductions.tax;

            return deductions;
        }

        function calculateDeductions() {
            const payType = document.getElementById('payType').value;
            const netPayField = document.getElementById('calculatedNetPay');
            const deductionPreview = document.getElementById('deductionPreview');
            let grossPay = 0;

            if (payType === 'Monthly') {
                const basicPay = parseFloat(document.getElementById('basicPay').value) || 0;
                const allowances = parseFloat(document.getElementById('allowances').value) || 0;
                grossPay = basicPay + allowances;
            } else if (payType === 'Hourly') {
                const hourlyRate = parseFloat(document.getElementById('hourlyRate').value) || 0;
                const hoursWorked = parseFloat(document.getElementById('hoursWorked').value) || 0;
                const overtimeHours = parseFloat(document.getElementById('overtimeHours').value) || 0;
                const overtimeRate = parseFloat(document.getElementById('overtimeRate').value) || 0;
                const allowances = parseFloat(document.getElementById('allowances').value) || 0;

                const regularPay = hourlyRate * hoursWorked;
                const overtimePay = overtimeHours * overtimeRate;
                grossPay = regularPay + overtimePay + allowances;
            }

            if (grossPay > 0) {
                // Calculate deductions
                const deductions = calculatePhilippineDeductions(grossPay);
                const otherDeductions = parseFloat(document.getElementById('otherDeductions').value) || 0;
                const totalDeductions = deductions.total + otherDeductions;
                const netPay = grossPay - totalDeductions;

                // Update preview
                document.getElementById('previewSSS').textContent = '₱' + deductions.sss.toLocaleString('en-PH', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                });
                document.getElementById('previewPhilHealth').textContent = '₱' + deductions.philhealth.toLocaleString('en-PH', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                });
                document.getElementById('previewPagIBIG').textContent = '₱' + deductions.pagibig.toLocaleString('en-PH', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                });
                document.getElementById('previewTax').textContent = '₱' + deductions.tax.toLocaleString('en-PH', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                });
                document.getElementById('previewTotalDeductions').textContent = '₱' + totalDeductions.toLocaleString('en-PH', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                });

                netPayField.value = '₱' + netPay.toLocaleString('en-PH', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                });
                deductionPreview.style.display = 'block';
            } else {
                netPayField.value = '';
                deductionPreview.style.display = 'none';
            }
        }

        function openAddModal() {
            document.getElementById('modalTitle').textContent = 'Add Salary Record';
            document.getElementById('salaryForm').reset();
            document.getElementById('recordId').value = '';
            document.getElementById('submitBtn').name = 'add_salary';
            document.getElementById('submitBtn').textContent = 'Add Record';
            togglePayTypeFields();
            document.getElementById('salaryModal').style.display = 'flex';
        }

        function openEditModal(recordId) {
            // In a real application, you would fetch the record data via AJAX
            // For this example, we'll just show the modal with the ID
            document.getElementById('modalTitle').textContent = 'Edit Salary Record';
            document.getElementById('recordId').value = recordId;
            document.getElementById('submitBtn').name = 'update_salary';
            document.getElementById('submitBtn').textContent = 'Update Record';

            // You would populate the form with existing data here
            // For now, we'll just show the modal
            document.getElementById('salaryModal').style.display = 'flex';
        }

        function viewSalaryRecord(recordId) {
            // In a real application, you would fetch the record data via AJAX
            // For this example, we'll create sample data
            const sampleData = {
                id: recordId,
                employee_name: 'Juan Dela Cruz',
                department: 'Operations',
                pay_period_start: '2024-01-01',
                pay_period_end: '2024-01-31',
                pay_type: 'Monthly',
                basic_pay: 15000,
                hourly_rate: 0,
                hours_worked: 0,
                overtime_hours: 0,
                overtime_rate: 0,
                allowances: 0,
                gross_pay: 15000,
                sss_deduction: 225,
                philhealth_deduction: 375,
                pagibig_deduction: 200,
                tax_deduction: 0,
                other_deductions: 0,
                total_deductions: 800,
                net_pay: 14200,
                status: 'Paid',
                payment_date: '2024-02-05'
            };

            // Format the data for display
            const payPeriod = new Date(sampleData.pay_period_start).toLocaleDateString() + ' - ' +
                new Date(sampleData.pay_period_end).toLocaleDateString();

            const paymentDate = sampleData.payment_date ?
                new Date(sampleData.payment_date).toLocaleDateString() : 'Not Paid';

            // Create the view content
            let viewContent = `
                <div class="salary-details">
                    <div>
                        <div class="detail-section">
                            <h4>Employee Information</h4>
                            <div class="detail-item">
                                <span class="detail-label">Employee Name:</span>
                                <span class="detail-value">${sampleData.employee_name}</span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Department:</span>
                                <span class="detail-value">${sampleData.department}</span>
                            </div>
                        </div>
                        
                        <div class="detail-section">
                            <h4>Pay Period & Status</h4>
                            <div class="detail-item">
                                <span class="detail-label">Pay Period:</span>
                                <span class="detail-value">${payPeriod}</span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Pay Type:</span>
                                <span class="detail-value">${sampleData.pay_type}</span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Status:</span>
                                <span class="detail-value"><span class="status-badge status-${sampleData.status}">${sampleData.status}</span></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Payment Date:</span>
                                <span class="detail-value">${paymentDate}</span>
                            </div>
                        </div>
                    </div>
                    
                    <div>
                        <div class="detail-section">
                            <h4>Salary Details</h4>
            `;

            if (sampleData.pay_type === 'Monthly') {
                viewContent += `
                    <div class="detail-item">
                        <span class="detail-label">Basic Pay:</span>
                        <span class="detail-value currency">₱${sampleData.basic_pay.toLocaleString()}</span>
                    </div>
                `;
            } else {
                viewContent += `
                    <div class="detail-item">
                        <span class="detail-label">Hourly Rate:</span>
                        <span class="detail-value currency">₱${sampleData.hourly_rate.toLocaleString()}/hr</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Hours Worked:</span>
                        <span class="detail-value">${sampleData.hours_worked} hours</span>
                    </div>
                `;
            }

            viewContent += `
                            <div class="detail-item">
                                <span class="detail-label">Allowances:</span>
                                <span class="detail-value currency">₱${sampleData.allowances.toLocaleString()}</span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Gross Pay:</span>
                                <span class="detail-value currency">₱${sampleData.gross_pay.toLocaleString()}</span>
                            </div>
                        </div>
                        
                        <div class="calculation-breakdown">
                            <h4>Philippine Statutory Deductions</h4>
                            <div class="deduction-item">
                                <span class="deduction-label">SSS (4.5% of MSC):</span>
                                <span class="deduction-value currency">₱${sampleData.sss_deduction.toLocaleString()}</span>
                            </div>
                            <div class="deduction-item">
                                <span class="deduction-label">PhilHealth (2.5%):</span>
                                <span class="deduction-value currency">₱${sampleData.philhealth_deduction.toLocaleString()}</span>
                            </div>
                            <div class="deduction-item">
                                <span class="deduction-label">Pag-IBIG (2%, max ₱200):</span>
                                <span class="deduction-value currency">₱${sampleData.pagibig_deduction.toLocaleString()}</span>
                            </div>
                            <div class="deduction-item">
                                <span class="deduction-label">Tax (TRAIN Law):</span>
                                <span class="deduction-value currency">₱${sampleData.tax_deduction.toLocaleString()}</span>
                            </div>
                            <div class="deduction-item">
                                <span class="deduction-label">Other Deductions:</span>
                                <span class="deduction-value currency">₱${sampleData.other_deductions.toLocaleString()}</span>
                            </div>
                            <div class="deduction-item" style="border-top: 1px solid #ccc; margin-top: 0.5rem; padding-top: 0.5rem;">
                                <span class="deduction-label"><strong>Total Deductions:</strong></span>
                                <span class="deduction-value currency"><strong>₱${sampleData.total_deductions.toLocaleString()}</strong></span>
                            </div>
                            <div class="deduction-item">
                                <span class="deduction-label"><strong>Net Pay:</strong></span>
                                <span class="deduction-value currency"><strong>₱${sampleData.net_pay.toLocaleString()}</strong></span>
                            </div>
                        </div>
                    </div>
                </div>
            `;

            document.getElementById('viewModalBody').innerHTML = viewContent;
            document.getElementById('viewModal').style.display = 'flex';
        }

        function closeModal() {
            document.getElementById('salaryModal').style.display = 'none';
        }

        function closeViewModal() {
            document.getElementById('viewModal').style.display = 'none';
        }

        function confirmDelete(recordId) {
            document.getElementById('deleteRecordId').value = recordId;
            document.getElementById('deleteModal').style.display = 'flex';
        }

        function closeDeleteModal() {
            document.getElementById('deleteModal').style.display = 'none';
        }

        function exportSalaryData(type) {
            // Redirect to the same page with export parameter
            window.location.href = `?export=${type}`;
        }

        function printSalaryRecord() {
            const printContent = document.getElementById('viewModalBody').innerHTML;
            const originalContent = document.body.innerHTML;

            document.body.innerHTML = `
                <html>
                    <head>
                        <title>Salary Record Print</title>
                        <style>
                            body { font-family: Arial, sans-serif; padding: 20px; }
                            .salary-details { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
                            .detail-section { margin-bottom: 20px; }
                            .detail-section h4 { border-bottom: 1px solid #ccc; padding-bottom: 5px; }
                            .detail-item { display: flex; justify-content: space-between; margin-bottom: 5px; }
                            .currency { font-family: 'Courier New', monospace; }
                            .status-badge { padding: 2px 8px; border-radius: 10px; font-size: 12px; }
                            .status-paid { background: #d4edda; color: #155724; }
                            @media print { body { padding: 0; } }
                        </style>
                    </head>
                    <body>
                        <h2>Salary Record Details</h2>
                        ${printContent}
                    </body>
                </html>
            `;

            window.print();
            document.body.innerHTML = originalContent;
            location.reload();
        }

        // Close modals when clicking outside
        window.onclick = function(event) {
            const salaryModal = document.getElementById('salaryModal');
            const viewModal = document.getElementById('viewModal');
            const deleteModal = document.getElementById('deleteModal');

            if (event.target === salaryModal) {
                salaryModal.style.display = 'none';
            }

            if (event.target === viewModal) {
                viewModal.style.display = 'none';
            }

            if (event.target === deleteModal) {
                deleteModal.style.display = 'none';
            }
        }
    </script>
</body>

</html>
<?php ob_end_flush(); ?>