<?php
// payroll-reports.php - Payroll Reports System with PDF Printing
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

// Database configuration - using include file
include '../config/db.php';

// Handle report generation
if (isset($_GET['generate_report']) && isset($_GET['report_type'])) {
    if (isset($_GET['format']) && $_GET['format'] === 'pdf') {
        generatePayrollReportPDF($conn, $_GET['report_type'], $_GET);
    } else {
        generatePayrollReport($conn, $_GET['report_type'], $_GET);
    }
    exit;
}

// Report Generation Function
function generatePayrollReport($conn, $report_type, $filters)
{
    switch ($report_type) {
        case 'payroll_summary':
            generatePayrollSummaryReport($conn, $filters);
            break;
        case 'tax_report':
            generateTaxReport($conn, $filters);
            break;
        case 'deduction_report':
            generateDeductionReport($conn, $filters);
            break;
        case 'employee_earnings':
            generateEmployeeEarningsReport($conn, $filters);
            break;
        default:
            die("Invalid report type");
    }
}

// PDF Report Generation Function
function generatePayrollReportPDF($conn, $report_type, $filters)
{
    // Create PDF content
    $html = generatePDFContent($conn, $report_type, $filters);

    // Generate PDF using browser's print functionality
    outputPDFHTML($html, $report_type);
    exit;
}

function generatePDFContent($conn, $report_type, $filters)
{
    $where_conditions = [];
    $params = [];

    // Build common filters
    if (!empty($filters['start_date'])) {
        $where_conditions[] = "sr.pay_period_start >= ?";
        $params[] = $filters['start_date'];
    }

    if (!empty($filters['end_date'])) {
        $where_conditions[] = "sr.pay_period_end <= ?";
        $params[] = $filters['end_date'];
    }

    if (!empty($filters['department'])) {
        $where_conditions[] = "e.department = ?";
        $params[] = $filters['department'];
    }

    $where_clause = '';
    if (!empty($where_conditions)) {
        $where_clause = "WHERE " . implode(" AND ", $where_conditions);
    }

    switch ($report_type) {
        case 'payroll_summary':
            return generatePayrollSummaryPDF($conn, $where_clause, $params, $filters);
        case 'tax_report':
            return generateTaxReportPDF($conn, $where_clause, $params, $filters);
        case 'deduction_report':
            return generateDeductionReportPDF($conn, $where_clause, $params, $filters);
        case 'employee_earnings':
            return generateEmployeeEarningsPDF($conn, $where_clause, $params, $filters);
        default:
            return "<h1>Invalid Report Type</h1>";
    }
}

function generatePayrollSummaryPDF($conn, $where_clause, $params, $filters)
{
    $sql = "
        SELECT 
            e.department,
            COUNT(DISTINCT sr.employee_id) as employee_count,
            COUNT(sr.id) as payslip_count,
            SUM(sr.gross_pay) as total_gross_pay,
            SUM(sr.total_deductions) as total_deductions,
            SUM(sr.net_pay) as total_net_pay,
            AVG(sr.net_pay) as avg_net_pay
        FROM salary_records sr
        JOIN employees e ON sr.employee_id = e.id
        $where_clause
        GROUP BY e.department
        ORDER BY total_net_pay DESC
    ";

    $stmt = $conn->prepare($sql);
    if (!empty($params)) {
        $stmt->bind_param(str_repeat('s', count($params)), ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();

    $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <title>Payroll Summary Report</title>
        <style>
            body { 
                font-family: Arial, sans-serif; 
                margin: 20px;
                color: #333;
            }
            .header { 
                text-align: center; 
                margin-bottom: 30px;
                border-bottom: 2px solid #4e73df;
                padding-bottom: 10px;
            }
            .company-name {
                font-size: 24px;
                font-weight: bold;
                color: #4e73df;
                margin-bottom: 5px;
            }
            .report-title {
                font-size: 20px;
                font-weight: bold;
                margin-bottom: 10px;
            }
            .report-info {
                font-size: 14px;
                color: #666;
                margin-bottom: 5px;
            }
            table {
                width: 100%;
                border-collapse: collapse;
                margin: 20px 0;
            }
            th {
                background-color: #4e73df;
                color: white;
                padding: 12px;
                text-align: left;
                border: 1px solid #ddd;
            }
            td {
                padding: 10px;
                border: 1px solid #ddd;
            }
            tr:nth-child(even) {
                background-color: #f8f9fc;
            }
            .total-row {
                background-color: #e74a3b !important;
                color: white;
                font-weight: bold;
            }
            .footer {
                text-align: center;
                margin-top: 30px;
                font-size: 12px;
                color: #666;
                border-top: 1px solid #ddd;
                padding-top: 10px;
            }
            @media print {
                body { margin: 0; }
                .no-print { display: none; }
                .print-btn { display: none; }
            }
        </style>
    </head>
    <body>
        <div class="header">
            <div class="company-name">HR PAYROLL SYSTEM</div>
            <div class="report-title">PAYROLL SUMMARY REPORT</div>
            <div class="report-info">Generated on: ' . date('F j, Y g:i A') . '</div>';

    if (!empty($filters['start_date']) || !empty($filters['end_date'])) {
        $period = "Period: ";
        $period .= !empty($filters['start_date']) ? date('M j, Y', strtotime($filters['start_date'])) : 'Start';
        $period .= " to ";
        $period .= !empty($filters['end_date']) ? date('M j, Y', strtotime($filters['end_date'])) : 'End';
        $html .= '<div class="report-info">' . $period . '</div>';
    }

    $html .= '
        </div>
        
        <table>
            <thead>
                <tr>
                    <th>Department</th>
                    <th>Employees</th>
                    <th>Payslips</th>
                    <th>Total Gross Pay</th>
                    <th>Total Deductions</th>
                    <th>Total Net Pay</th>
                    <th>Average Net Pay</th>
                </tr>
            </thead>
            <tbody>';

    $grand_total_gross = 0;
    $grand_total_deductions = 0;
    $grand_total_net = 0;

    while ($row = $result->fetch_assoc()) {
        $html .= '
                <tr>
                    <td>' . htmlspecialchars($row['department']) . '</td>
                    <td>' . $row['employee_count'] . '</td>
                    <td>' . $row['payslip_count'] . '</td>
                    <td>₱' . number_format($row['total_gross_pay'], 2) . '</td>
                    <td>₱' . number_format($row['total_deductions'], 2) . '</td>
                    <td>₱' . number_format($row['total_net_pay'], 2) . '</td>
                    <td>₱' . number_format($row['avg_net_pay'], 2) . '</td>
                </tr>';

        $grand_total_gross += $row['total_gross_pay'];
        $grand_total_deductions += $row['total_deductions'];
        $grand_total_net += $row['total_net_pay'];
    }

    $html .= '
                <tr class="total-row">
                    <td><strong>GRAND TOTAL</strong></td>
                    <td></td>
                    <td></td>
                    <td><strong>₱' . number_format($grand_total_gross, 2) . '</strong></td>
                    <td><strong>₱' . number_format($grand_total_deductions, 2) . '</strong></td>
                    <td><strong>₱' . number_format($grand_total_net, 2) . '</strong></td>
                    <td></td>
                </tr>
            </tbody>
        </table>

        <div class="footer">
            <p>Generated by HR Payroll System | Page 1 of 1</p>
        </div>

        <div class="no-print" style="text-align: center; margin-top: 20px;">
            <button class="print-btn" onclick="window.print()" style="
                background: #4e73df;
                color: white;
                border: none;
                padding: 10px 20px;
                border-radius: 5px;
                cursor: pointer;
                font-size: 16px;
            ">
                🖨️ Print PDF
            </button>
            <button class="print-btn" onclick="window.close()" style="
                background: #6c757d;
                color: white;
                border: none;
                padding: 10px 20px;
                border-radius: 5px;
                cursor: pointer;
                font-size: 16px;
                margin-left: 10px;
            ">
                ❌ Close
            </button>
        </div>

        <script>
            // Auto-print and close after printing
            window.onload = function() {
                // Auto-print
                window.print();
                
                // Close window after print
                window.onafterprint = function() {
                    setTimeout(function() {
                        window.close();
                    }, 500);
                };
            };
        </script>
    </body>
    </html>';

    return $html;
}

function generateTaxReportPDF($conn, $where_clause, $params, $filters)
{
    $sql = "
        SELECT 
            e.name as employee_name,
            e.department,
            e.employee_id,
            SUM(sr.tax_deduction) as total_tax,
            SUM(sr.gross_pay) as total_gross,
            COUNT(sr.id) as period_count
        FROM salary_records sr
        JOIN employees e ON sr.employee_id = e.id
        $where_clause
        GROUP BY sr.employee_id
        HAVING total_tax > 0
        ORDER BY total_tax DESC
    ";

    $stmt = $conn->prepare($sql);
    if (!empty($params)) {
        $stmt->bind_param(str_repeat('s', count($params)), ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();

    $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <title>Tax Deduction Report</title>
        <style>
            body { 
                font-family: Arial, sans-serif; 
                margin: 20px;
                color: #333;
            }
            .header { 
                text-align: center; 
                margin-bottom: 30px;
                border-bottom: 2px solid #e74a3b;
                padding-bottom: 10px;
            }
            .company-name {
                font-size: 24px;
                font-weight: bold;
                color: #e74a3b;
                margin-bottom: 5px;
            }
            .report-title {
                font-size: 20px;
                font-weight: bold;
                margin-bottom: 10px;
            }
            .report-info {
                font-size: 14px;
                color: #666;
                margin-bottom: 5px;
            }
            table {
                width: 100%;
                border-collapse: collapse;
                margin: 20px 0;
            }
            th {
                background-color: #e74a3b;
                color: white;
                padding: 12px;
                text-align: left;
                border: 1px solid #ddd;
            }
            td {
                padding: 10px;
                border: 1px solid #ddd;
            }
            tr:nth-child(even) {
                background-color: #f8f9fc;
            }
            .total-row {
                background-color: #4e73df !important;
                color: white;
                font-weight: bold;
            }
            .footer {
                text-align: center;
                margin-top: 30px;
                font-size: 12px;
                color: #666;
                border-top: 1px solid #ddd;
                padding-top: 10px;
            }
            @media print {
                body { margin: 0; }
                .no-print { display: none; }
                .print-btn { display: none; }
            }
        </style>
    </head>
    <body>
        <div class="header">
            <div class="company-name">HR PAYROLL SYSTEM</div>
            <div class="report-title">TAX DEDUCTION REPORT</div>
            <div class="report-info">Generated on: ' . date('F j, Y g:i A') . '</div>';

    if (!empty($filters['start_date']) || !empty($filters['end_date'])) {
        $period = "Period: ";
        $period .= !empty($filters['start_date']) ? date('M j, Y', strtotime($filters['start_date'])) : 'Start';
        $period .= " to ";
        $period .= !empty($filters['end_date']) ? date('M j, Y', strtotime($filters['end_date'])) : 'End';
        $html .= '<div class="report-info">' . $period . '</div>';
    }

    $html .= '
        </div>
        
        <table>
            <thead>
                <tr>
                    <th>Employee Name</th>
                    <th>Department</th>
                    <th>Employee ID</th>
                    <th>Total Gross Pay</th>
                    <th>Total Tax</th>
                    <th>Pay Periods</th>
                </tr>
            </thead>
            <tbody>';

    $total_tax = 0;
    $total_gross = 0;

    while ($row = $result->fetch_assoc()) {
        $html .= '
                <tr>
                    <td>' . htmlspecialchars($row['employee_name']) . '</td>
                    <td>' . htmlspecialchars($row['department']) . '</td>
                    <td>' . htmlspecialchars($row['employee_id']) . '</td>
                    <td>₱' . number_format($row['total_gross'], 2) . '</td>
                    <td>₱' . number_format($row['total_tax'], 2) . '</td>
                    <td>' . $row['period_count'] . '</td>
                </tr>';

        $total_tax += $row['total_tax'];
        $total_gross += $row['total_gross'];
    }

    $html .= '
                <tr class="total-row">
                    <td colspan="3"><strong>TOTAL</strong></td>
                    <td><strong>₱' . number_format($total_gross, 2) . '</strong></td>
                    <td><strong>₱' . number_format($total_tax, 2) . '</strong></td>
                    <td></td>
                </tr>
            </tbody>
        </table>

        <div class="footer">
            <p>Generated by HR Payroll System | Page 1 of 1</p>
        </div>

        <div class="no-print" style="text-align: center; margin-top: 20px;">
            <button class="print-btn" onclick="window.print()" style="
                background: #4e73df;
                color: white;
                border: none;
                padding: 10px 20px;
                border-radius: 5px;
                cursor: pointer;
                font-size: 16px;
            ">
                🖨️ Print PDF
            </button>
            <button class="print-btn" onclick="window.close()" style="
                background: #6c757d;
                color: white;
                border: none;
                padding: 10px 20px;
                border-radius: 5px;
                cursor: pointer;
                font-size: 16px;
                margin-left: 10px;
            ">
                ❌ Close
            </button>
        </div>

        <script>
            window.onload = function() {
                window.print();
                window.onafterprint = function() {
                    setTimeout(function() {
                        window.close();
                    }, 500);
                };
            };
        </script>
    </body>
    </html>';

    return $html;
}

function generateDeductionReportPDF($conn, $where_clause, $params, $filters)
{
    $sql = "
        SELECT 
            e.name as employee_name,
            e.department,
            e.employee_id,
            SUM(sr.sss_deduction) as total_sss,
            SUM(sr.philhealth_deduction) as total_philhealth,
            SUM(sr.pagibig_deduction) as total_pagibig,
            SUM(sr.tax_deduction) as total_tax,
            SUM(sr.other_deductions) as total_other,
            SUM(sr.total_deductions) as total_deductions
        FROM salary_records sr
        JOIN employees e ON sr.employee_id = e.id
        $where_clause
        GROUP BY sr.employee_id
        HAVING total_deductions > 0
        ORDER BY total_deductions DESC
    ";

    $stmt = $conn->prepare($sql);
    if (!empty($params)) {
        $stmt->bind_param(str_repeat('s', count($params)), ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();

    $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <title>Deduction Summary Report</title>
        <style>
            body { 
                font-family: Arial, sans-serif; 
                margin: 20px;
                color: #333;
            }
            .header { 
                text-align: center; 
                margin-bottom: 30px;
                border-bottom: 2px solid #f6c23e;
                padding-bottom: 10px;
            }
            .company-name {
                font-size: 24px;
                font-weight: bold;
                color: #f6c23e;
                margin-bottom: 5px;
            }
            .report-title {
                font-size: 20px;
                font-weight: bold;
                margin-bottom: 10px;
            }
            .report-info {
                font-size: 14px;
                color: #666;
                margin-bottom: 5px;
            }
            table {
                width: 100%;
                border-collapse: collapse;
                margin: 20px 0;
            }
            th {
                background-color: #f6c23e;
                color: #212529;
                padding: 12px;
                text-align: left;
                border: 1px solid #ddd;
            }
            td {
                padding: 10px;
                border: 1px solid #ddd;
            }
            tr:nth-child(even) {
                background-color: #f8f9fc;
            }
            .total-row {
                background-color: #4e73df !important;
                color: white;
                font-weight: bold;
            }
            .footer {
                text-align: center;
                margin-top: 30px;
                font-size: 12px;
                color: #666;
                border-top: 1px solid #ddd;
                padding-top: 10px;
            }
            @media print {
                body { margin: 0; }
                .no-print { display: none; }
                .print-btn { display: none; }
            }
        </style>
    </head>
    <body>
        <div class="header">
            <div class="company-name">HR PAYROLL SYSTEM</div>
            <div class="report-title">DEDUCTION SUMMARY REPORT</div>
            <div class="report-info">Generated on: ' . date('F j, Y g:i A') . '</div>';

    if (!empty($filters['start_date']) || !empty($filters['end_date'])) {
        $period = "Period: ";
        $period .= !empty($filters['start_date']) ? date('M j, Y', strtotime($filters['start_date'])) : 'Start';
        $period .= " to ";
        $period .= !empty($filters['end_date']) ? date('M j, Y', strtotime($filters['end_date'])) : 'End';
        $html .= '<div class="report-info">' . $period . '</div>';
    }

    $html .= '
        </div>
        
        <table>
            <thead>
                <tr>
                    <th>Employee Name</th>
                    <th>Department</th>
                    <th>Employee ID</th>
                    <th>SSS</th>
                    <th>PhilHealth</th>
                    <th>Pag-IBIG</th>
                    <th>Tax</th>
                    <th>Other</th>
                    <th>Total</th>
                </tr>
            </thead>
            <tbody>';

    $totals = ['sss' => 0, 'philhealth' => 0, 'pagibig' => 0, 'tax' => 0, 'other' => 0, 'total' => 0];

    while ($row = $result->fetch_assoc()) {
        $html .= '
                <tr>
                    <td>' . htmlspecialchars($row['employee_name']) . '</td>
                    <td>' . htmlspecialchars($row['department']) . '</td>
                    <td>' . htmlspecialchars($row['employee_id']) . '</td>
                    <td>₱' . number_format($row['total_sss'], 2) . '</td>
                    <td>₱' . number_format($row['total_philhealth'], 2) . '</td>
                    <td>₱' . number_format($row['total_pagibig'], 2) . '</td>
                    <td>₱' . number_format($row['total_tax'], 2) . '</td>
                    <td>₱' . number_format($row['total_other'], 2) . '</td>
                    <td>₱' . number_format($row['total_deductions'], 2) . '</td>
                </tr>';

        $totals['sss'] += $row['total_sss'];
        $totals['philhealth'] += $row['total_philhealth'];
        $totals['pagibig'] += $row['total_pagibig'];
        $totals['tax'] += $row['total_tax'];
        $totals['other'] += $row['total_other'];
        $totals['total'] += $row['total_deductions'];
    }

    $html .= '
                <tr class="total-row">
                    <td colspan="3"><strong>TOTAL</strong></td>
                    <td><strong>₱' . number_format($totals['sss'], 2) . '</strong></td>
                    <td><strong>₱' . number_format($totals['philhealth'], 2) . '</strong></td>
                    <td><strong>₱' . number_format($totals['pagibig'], 2) . '</strong></td>
                    <td><strong>₱' . number_format($totals['tax'], 2) . '</strong></td>
                    <td><strong>₱' . number_format($totals['other'], 2) . '</strong></td>
                    <td><strong>₱' . number_format($totals['total'], 2) . '</strong></td>
                </tr>
            </tbody>
        </table>

        <div class="footer">
            <p>Generated by HR Payroll System | Page 1 of 1</p>
        </div>

        <div class="no-print" style="text-align: center; margin-top: 20px;">
            <button class="print-btn" onclick="window.print()" style="
                background: #4e73df;
                color: white;
                border: none;
                padding: 10px 20px;
                border-radius: 5px;
                cursor: pointer;
                font-size: 16px;
            ">
                🖨️ Print PDF
            </button>
            <button class="print-btn" onclick="window.close()" style="
                background: #6c757d;
                color: white;
                border: none;
                padding: 10px 20px;
                border-radius: 5px;
                cursor: pointer;
                font-size: 16px;
                margin-left: 10px;
            ">
                ❌ Close
            </button>
        </div>

        <script>
            window.onload = function() {
                window.print();
                window.onafterprint = function() {
                    setTimeout(function() {
                        window.close();
                    }, 500);
                };
            };
        </script>
    </body>
    </html>';

    return $html;
}

function generateEmployeeEarningsPDF($conn, $where_clause, $params, $filters)
{
    $sql = "
        SELECT 
            e.name as employee_name,
            e.department,
            e.employee_id,
            e.position,
            SUM(sr.basic_pay) as total_basic,
            SUM(sr.allowances) as total_allowances,
            SUM(sr.overtime_hours * sr.overtime_rate) as total_overtime,
            SUM(sr.gross_pay) as total_gross,
            SUM(sr.net_pay) as total_net,
            COUNT(sr.id) as period_count
        FROM salary_records sr
        JOIN employees e ON sr.employee_id = e.id
        $where_clause
        GROUP BY sr.employee_id
        ORDER BY total_net DESC
    ";

    $stmt = $conn->prepare($sql);
    if (!empty($params)) {
        $stmt->bind_param(str_repeat('s', count($params)), ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();

    $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <title>Employee Earnings Report</title>
        <style>
            body { 
                font-family: Arial, sans-serif; 
                margin: 20px;
                color: #333;
            }
            .header { 
                text-align: center; 
                margin-bottom: 30px;
                border-bottom: 2px solid #1cc88a;
                padding-bottom: 10px;
            }
            .company-name {
                font-size: 24px;
                font-weight: bold;
                color: #1cc88a;
                margin-bottom: 5px;
            }
            .report-title {
                font-size: 20px;
                font-weight: bold;
                margin-bottom: 10px;
            }
            .report-info {
                font-size: 14px;
                color: #666;
                margin-bottom: 5px;
            }
            table {
                width: 100%;
                border-collapse: collapse;
                margin: 20px 0;
            }
            th {
                background-color: #1cc88a;
                color: white;
                padding: 12px;
                text-align: left;
                border: 1px solid #ddd;
            }
            td {
                padding: 10px;
                border: 1px solid #ddd;
            }
            tr:nth-child(even) {
                background-color: #f8f9fc;
            }
            .total-row {
                background-color: #4e73df !important;
                color: white;
                font-weight: bold;
            }
            .footer {
                text-align: center;
                margin-top: 30px;
                font-size: 12px;
                color: #666;
                border-top: 1px solid #ddd;
                padding-top: 10px;
            }
            @media print {
                body { margin: 0; }
                .no-print { display: none; }
                .print-btn { display: none; }
            }
        </style>
    </head>
    <body>
        <div class="header">
            <div class="company-name">HR PAYROLL SYSTEM</div>
            <div class="report-title">EMPLOYEE EARNINGS REPORT</div>
            <div class="report-info">Generated on: ' . date('F j, Y g:i A') . '</div>';

    if (!empty($filters['start_date']) || !empty($filters['end_date'])) {
        $period = "Period: ";
        $period .= !empty($filters['start_date']) ? date('M j, Y', strtotime($filters['start_date'])) : 'Start';
        $period .= " to ";
        $period .= !empty($filters['end_date']) ? date('M j, Y', strtotime($filters['end_date'])) : 'End';
        $html .= '<div class="report-info">' . $period . '</div>';
    }

    $html .= '
        </div>
        
        <table>
            <thead>
                <tr>
                    <th>Employee Name</th>
                    <th>Department</th>
                    <th>Position</th>
                    <th>Employee ID</th>
                    <th>Basic Pay</th>
                    <th>Allowances</th>
                    <th>Overtime</th>
                    <th>Gross Pay</th>
                    <th>Net Pay</th>
                    <th>Periods</th>
                </tr>
            </thead>
            <tbody>';

    $totals = ['basic' => 0, 'allowances' => 0, 'overtime' => 0, 'gross' => 0, 'net' => 0];

    while ($row = $result->fetch_assoc()) {
        $html .= '
                <tr>
                    <td>' . htmlspecialchars($row['employee_name']) . '</td>
                    <td>' . htmlspecialchars($row['department']) . '</td>
                    <td>' . htmlspecialchars($row['position']) . '</td>
                    <td>' . htmlspecialchars($row['employee_id']) . '</td>
                    <td>₱' . number_format($row['total_basic'], 2) . '</td>
                    <td>₱' . number_format($row['total_allowances'], 2) . '</td>
                    <td>₱' . number_format($row['total_overtime'], 2) . '</td>
                    <td>₱' . number_format($row['total_gross'], 2) . '</td>
                    <td>₱' . number_format($row['total_net'], 2) . '</td>
                    <td>' . $row['period_count'] . '</td>
                </tr>';

        $totals['basic'] += $row['total_basic'];
        $totals['allowances'] += $row['total_allowances'];
        $totals['overtime'] += $row['total_overtime'];
        $totals['gross'] += $row['total_gross'];
        $totals['net'] += $row['total_net'];
    }

    $html .= '
                <tr class="total-row">
                    <td colspan="4"><strong>TOTAL</strong></td>
                    <td><strong>₱' . number_format($totals['basic'], 2) . '</strong></td>
                    <td><strong>₱' . number_format($totals['allowances'], 2) . '</strong></td>
                    <td><strong>₱' . number_format($totals['overtime'], 2) . '</strong></td>
                    <td><strong>₱' . number_format($totals['gross'], 2) . '</strong></td>
                    <td><strong>₱' . number_format($totals['net'], 2) . '</strong></td>
                    <td></td>
                </tr>
            </tbody>
        </table>

        <div class="footer">
            <p>Generated by HR Payroll System | Page 1 of 1</p>
        </div>

        <div class="no-print" style="text-align: center; margin-top: 20px;">
            <button class="print-btn" onclick="window.print()" style="
                background: #4e73df;
                color: white;
                border: none;
                padding: 10px 20px;
                border-radius: 5px;
                cursor: pointer;
                font-size: 16px;
            ">
                🖨️ Print PDF
            </button>
            <button class="print-btn" onclick="window.close()" style="
                background: #6c757d;
                color: white;
                border: none;
                padding: 10px 20px;
                border-radius: 5px;
                cursor: pointer;
                font-size: 16px;
                margin-left: 10px;
            ">
                ❌ Close
            </button>
        </div>

        <script>
            window.onload = function() {
                window.print();
                window.onafterprint = function() {
                    setTimeout(function() {
                        window.close();
                    }, 500);
                };
            };
        </script>
    </body>
    </html>';

    return $html;
}

function outputPDFHTML($html, $report_type)
{
    header('Content-Type: text/html');
    echo $html;
    exit;
}

// Original Excel report functions remain the same...
function generatePayrollSummaryReport($conn, $filters)
{
    // ... (keep your existing Excel generation code)
}

function generateTaxReport($conn, $filters)
{
    // ... (keep your existing Excel generation code)
}

function generateDeductionReport($conn, $filters)
{
    // ... (keep your existing Excel generation code)
}

function generateEmployeeEarningsReport($conn, $filters)
{
    // ... (keep your existing Excel generation code)
}

// Get departments for dropdown
$departments = $conn->query("SELECT DISTINCT department FROM employees WHERE department IS NOT NULL ORDER BY department");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payroll Reports | HR System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Your existing CSS styles remain exactly the same */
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

        .btn-warning {
            background: var(--warning-color);
            color: #212529;
        }

        .btn-info {
            background: var(--info-color);
            color: white;
        }

        .btn-secondary {
            background: #6c757d;
            color: white;
        }

        .btn-sm {
            padding: 0.5rem 1rem;
            font-size: 0.9rem;
        }

        .reports-container {
            padding: 0 1.5rem 1.5rem;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
        }

        .report-card {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            padding: 1.5rem;
            transition: all 0.3s;
            border: 1px solid #e3e6f0;
        }

        body.dark-mode .report-card {
            background: var(--dark-card);
            border-color: #4a5568;
        }

        .report-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 0.5rem 2rem 0 rgba(58, 59, 69, 0.2);
        }

        .report-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 1rem;
            font-size: 1.5rem;
        }

        .report-icon.payroll {
            background: rgba(78, 115, 223, 0.1);
            color: var(--primary-color);
        }

        .report-icon.tax {
            background: rgba(231, 74, 59, 0.1);
            color: var(--danger-color);
        }

        .report-icon.deduction {
            background: rgba(246, 194, 62, 0.1);
            color: var(--warning-color);
        }

        .report-icon.earnings {
            background: rgba(28, 200, 138, 0.1);
            color: var(--success-color);
        }

        .report-title {
            font-size: 1.1rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .report-description {
            color: #6c757d;
            font-size: 0.9rem;
            margin-bottom: 1.5rem;
            line-height: 1.5;
        }

        body.dark-mode .report-description {
            color: #a0aec0;
        }

        .report-actions {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .format-buttons {
            display: flex;
            gap: 0.5rem;
        }

        @media(max-width:768px) {
            .main-content {
                padding: 1rem;
            }

            .filters-form {
                grid-template-columns: 1fr;
            }

            .filter-actions {
                flex-direction: column;
            }

            .reports-container {
                grid-template-columns: 1fr;
                padding: 0 1rem 1rem;
            }

            .report-actions {
                flex-direction: column;
            }

            .format-buttons {
                flex-direction: column;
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

            .report-actions {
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
                    <i class="fas fa-chart-bar"></i>
                    Payroll Reports
                </h1>
                <p class="page-subtitle">Generate comprehensive payroll reports and analytics in Excel or PDF format</p>
            </div>

            <!-- Navigation -->
            <div class="nav-container">
                <nav class="nav-breadcrumb">
                    <a href="../hr-dashboard/index.php" class="nav-link">
                        <i class="fas fa-home"></i>
                        Dashboard
                    </a>
                    <i class="fas fa-chevron-right"></i>
                    <span>Payroll Reports</span>
                </nav>
            </div>

            <!-- Filters Section -->
            <div class="filters-container">
                <div class="filters-header">
                    <h2 class="filters-title">
                        <i class="fas fa-filter"></i>
                        Report Filters
                    </h2>
                </div>
                <form method="GET" action="" class="filters-form">
                    <div class="form-group">
                        <label class="form-label">Start Date</label>
                        <input type="date" name="start_date" class="form-input"
                            value="<?php echo isset($_GET['start_date']) ? $_GET['start_date'] : ''; ?>">
                    </div>

                    <div class="form-group">
                        <label class="form-label">End Date</label>
                        <input type="date" name="end_date" class="form-input"
                            value="<?php echo isset($_GET['end_date']) ? $_GET['end_date'] : ''; ?>">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Department</label>
                        <select name="department" class="form-select">
                            <option value="">All Departments</option>
                            <?php while ($dept = $departments->fetch_assoc()): ?>
                                <option value="<?php echo htmlspecialchars($dept['department']); ?>"
                                    <?php echo (isset($_GET['department']) && $_GET['department'] == $dept['department']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($dept['department']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <div class="filter-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search"></i>
                            Apply Filters
                        </button>
                        <a href="payroll-reports.php" class="btn btn-secondary">
                            <i class="fas fa-redo"></i>
                            Reset
                        </a>
                    </div>
                </form>
            </div>

            <!-- Reports Section -->
            <div class="reports-container">
                <!-- Payroll Summary Report -->
                <div class="report-card">
                    <div class="report-icon payroll">
                        <i class="fas fa-file-invoice-dollar"></i>
                    </div>
                    <h3 class="report-title">Payroll Summary</h3>
                    <p class="report-description">
                        Comprehensive overview of payroll by department including gross pay, deductions, and net pay totals.
                    </p>
                    <div class="report-actions">
                        <div class="format-buttons">
                            <form method="GET" style="display: inline;">
                                <input type="hidden" name="generate_report" value="1">
                                <input type="hidden" name="report_type" value="payroll_summary">
                                <input type="hidden" name="start_date" value="<?php echo isset($_GET['start_date']) ? $_GET['start_date'] : ''; ?>">
                                <input type="hidden" name="end_date" value="<?php echo isset($_GET['end_date']) ? $_GET['end_date'] : ''; ?>">
                                <input type="hidden" name="department" value="<?php echo isset($_GET['department']) ? $_GET['department'] : ''; ?>">
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <i class="fas fa-file-excel"></i> Excel
                                </button>
                            </form>
                            <form method="GET" target="_blank" style="display: inline;">
                                <input type="hidden" name="generate_report" value="1">
                                <input type="hidden" name="report_type" value="payroll_summary">
                                <input type="hidden" name="format" value="pdf">
                                <input type="hidden" name="start_date" value="<?php echo isset($_GET['start_date']) ? $_GET['start_date'] : ''; ?>">
                                <input type="hidden" name="end_date" value="<?php echo isset($_GET['end_date']) ? $_GET['end_date'] : ''; ?>">
                                <input type="hidden" name="department" value="<?php echo isset($_GET['department']) ? $_GET['department'] : ''; ?>">
                                <button type="submit" class="btn btn-danger btn-sm">
                                    <i class="fas fa-file-pdf"></i> PDF
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Tax Report -->
                <div class="report-card">
                    <div class="report-icon tax">
                        <i class="fas fa-receipt"></i>
                    </div>
                    <h3 class="report-title">Tax Deduction Report</h3>
                    <p class="report-description">
                        Detailed breakdown of tax deductions by employee with gross pay comparisons and period counts.
                    </p>
                    <div class="report-actions">
                        <div class="format-buttons">
                            <form method="GET" style="display: inline;">
                                <input type="hidden" name="generate_report" value="1">
                                <input type="hidden" name="report_type" value="tax_report">
                                <input type="hidden" name="start_date" value="<?php echo isset($_GET['start_date']) ? $_GET['start_date'] : ''; ?>">
                                <input type="hidden" name="end_date" value="<?php echo isset($_GET['end_date']) ? $_GET['end_date'] : ''; ?>">
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <i class="fas fa-file-excel"></i> Excel
                                </button>
                            </form>
                            <form method="GET" target="_blank" style="display: inline;">
                                <input type="hidden" name="generate_report" value="1">
                                <input type="hidden" name="report_type" value="tax_report">
                                <input type="hidden" name="format" value="pdf">
                                <input type="hidden" name="start_date" value="<?php echo isset($_GET['start_date']) ? $_GET['start_date'] : ''; ?>">
                                <input type="hidden" name="end_date" value="<?php echo isset($_GET['end_date']) ? $_GET['end_date'] : ''; ?>">
                                <button type="submit" class="btn btn-danger btn-sm">
                                    <i class="fas fa-file-pdf"></i> PDF
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Deduction Report -->
                <div class="report-card">
                    <div class="report-icon deduction">
                        <i class="fas fa-hand-holding-usd"></i>
                    </div>
                    <h3 class="report-title">Deduction Summary</h3>
                    <p class="report-description">
                        Complete breakdown of all deductions including SSS, PhilHealth, Pag-IBIG, taxes, and other deductions.
                    </p>
                    <div class="report-actions">
                        <div class="format-buttons">
                            <form method="GET" style="display: inline;">
                                <input type="hidden" name="generate_report" value="1">
                                <input type="hidden" name="report_type" value="deduction_report">
                                <input type="hidden" name="start_date" value="<?php echo isset($_GET['start_date']) ? $_GET['start_date'] : ''; ?>">
                                <input type="hidden" name="end_date" value="<?php echo isset($_GET['end_date']) ? $_GET['end_date'] : ''; ?>">
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <i class="fas fa-file-excel"></i> Excel
                                </button>
                            </form>
                            <form method="GET" target="_blank" style="display: inline;">
                                <input type="hidden" name="generate_report" value="1">
                                <input type="hidden" name="report_type" value="deduction_report">
                                <input type="hidden" name="format" value="pdf">
                                <input type="hidden" name="start_date" value="<?php echo isset($_GET['start_date']) ? $_GET['start_date'] : ''; ?>">
                                <input type="hidden" name="end_date" value="<?php echo isset($_GET['end_date']) ? $_GET['end_date'] : ''; ?>">
                                <button type="submit" class="btn btn-danger btn-sm">
                                    <i class="fas fa-file-pdf"></i> PDF
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Employee Earnings Report -->
                <div class="report-card">
                    <div class="report-icon earnings">
                        <i class="fas fa-user-tie"></i>
                    </div>
                    <h3 class="report-title">Employee Earnings</h3>
                    <p class="report-description">
                        Detailed earnings analysis including basic pay, allowances, overtime, gross pay, and net pay by employee.
                    </p>
                    <div class="report-actions">
                        <div class="format-buttons">
                            <form method="GET" style="display: inline;">
                                <input type="hidden" name="generate_report" value="1">
                                <input type="hidden" name="report_type" value="employee_earnings">
                                <input type="hidden" name="start_date" value="<?php echo isset($_GET['start_date']) ? $_GET['start_date'] : ''; ?>">
                                <input type="hidden" name="end_date" value="<?php echo isset($_GET['end_date']) ? $_GET['end_date'] : ''; ?>">
                                <input type="hidden" name="department" value="<?php echo isset($_GET['department']) ? $_GET['department'] : ''; ?>">
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <i class="fas fa-file-excel"></i> Excel
                                </button>
                            </form>
                            <form method="GET" target="_blank" style="display: inline;">
                                <input type="hidden" name="generate_report" value="1">
                                <input type="hidden" name="report_type" value="employee_earnings">
                                <input type="hidden" name="format" value="pdf">
                                <input type="hidden" name="start_date" value="<?php echo isset($_GET['start_date']) ? $_GET['start_date'] : ''; ?>">
                                <input type="hidden" name="end_date" value="<?php echo isset($_GET['end_date']) ? $_GET['end_date'] : ''; ?>">
                                <input type="hidden" name="department" value="<?php echo isset($_GET['department']) ? $_GET['department'] : ''; ?>">
                                <button type="submit" class="btn btn-danger btn-sm">
                                    <i class="fas fa-file-pdf"></i> PDF
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>

</html>