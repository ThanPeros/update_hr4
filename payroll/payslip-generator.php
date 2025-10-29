<?php
// payslip-generator.php - Standalone Payslip Generation System
include '../includes/sidebar.php';
// Start session and output buffering
ob_start();


// Include database configuration
include '../config/db.php';

// Handle PDF generation FIRST - before any HTML output
if (isset($_GET['generate_pdf']) && isset($_GET['record_id'])) {
    generatePayslipPDF($conn, $_GET['record_id']);
    exit;
}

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

$currentTheme = $_SESSION['theme'];

// Simple PDF Generation Function
function generatePayslipPDF($conn, $record_id)
{
    // Get salary record data
    $stmt = $conn->prepare("
        SELECT sr.*, e.name as employee_name, e.department, e.employee_id as emp_code
        FROM salary_records sr 
        JOIN employees e ON sr.employee_id = e.id 
        WHERE sr.id = ?
    ");
    $stmt->bind_param("i", $record_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $record = $result->fetch_assoc();
    $stmt->close();

    if (!$record) {
        showErrorPage("Record not found. The requested payslip does not exist.");
        return;
    }

    // Create basic HTML PDF
    $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
        <title>Payslip - ' . htmlspecialchars($record['employee_name']) . '</title>
        <style>
            body { font-family: Arial, sans-serif; margin: 20px; line-height: 1.4; }
            .header { text-align: center; margin-bottom: 30px; border-bottom: 2px solid #333; padding-bottom: 20px; }
            .company { font-size: 22px; font-weight: bold; margin-bottom: 10px; }
            .payslip-title { font-size: 20px; font-weight: bold; margin: 15px 0; color: #2c3e50; }
            .info-section { margin: 20px 0; }
            .section-title { background: #34495e; color: white; padding: 10px; font-weight: bold; margin-bottom: 10px; }
            .row { display: flex; margin-bottom: 8px; }
            .col { flex: 1; padding: 8px; }
            .border-bottom { border-bottom: 1px solid #ddd; }
            .text-right { text-align: right; }
            .text-center { text-align: center; }
            .text-bold { font-weight: bold; }
            .currency { font-family: "Courier New", monospace; }
            .summary { background: #f8f9fa; padding: 15px; border-radius: 5px; margin: 20px 0; }
            .net-pay { background: #2c3e50; color: white; padding: 15px; border-radius: 5px; font-size: 18px; }
            .footer { text-align: center; margin-top: 30px; padding-top: 20px; border-top: 1px solid #ddd; font-style: italic; color: #666; }
            table { width: 100%; border-collapse: collapse; margin: 10px 0; }
            th, td { border: 1px solid #ddd; padding: 12px; text-align: left; }
            th { background-color: #34495e; color: white; }
        </style>
    </head>
    <body>
        <div class="header">
            <div class="company">COMPANY NAME CORPORATION</div>
            <div>123 Business Avenue, Makati City, Philippines</div>
            <div>Tel: (02) 1234-5678 | Email: hr@company.com</div>
            <div class="payslip-title">EMPLOYEE PAYSLIP</div>
            <div><strong>Pay Period:</strong> ' . date('F j, Y', strtotime($record['pay_period_start'])) . ' to ' . date('F j, Y', strtotime($record['pay_period_end'])) . '</div>
        </div>
        
        <div class="info-section">
            <div class="section-title">EMPLOYEE & PAYMENT INFORMATION</div>
            <div class="row">
                <div class="col">
                    <div class="text-bold">Employee Information</div>
                    <div class="row border-bottom">
                        <div class="col"><strong>Name:</strong></div>
                        <div class="col">' . htmlspecialchars($record['employee_name']) . '</div>
                    </div>
                    <div class="row border-bottom">
                        <div class="col"><strong>Employee ID:</strong></div>
                        <div class="col">' . htmlspecialchars($record['emp_code'] ?? 'N/A') . '</div>
                    </div>
                    <div class="row border-bottom">
                        <div class="col"><strong>Department:</strong></div>
                        <div class="col">' . htmlspecialchars($record['department']) . '</div>
                    </div>
                </div>
                <div class="col">
                    <div class="text-bold">Payment Details</div>
                    <div class="row border-bottom">
                        <div class="col"><strong>Pay Date:</strong></div>
                        <div class="col">' . ($record['payment_date'] ? date('M j, Y', strtotime($record['payment_date'])) : 'Pending') . '</div>
                    </div>
                    <div class="row border-bottom">
                        <div class="col"><strong>Pay Type:</strong></div>
                        <div class="col">' . htmlspecialchars($record['pay_type']) . '</div>
                    </div>
                    <div class="row border-bottom">
                        <div class="col"><strong>Status:</strong></div>
                        <div class="col">' . htmlspecialchars($record['status']) . '</div>
                    </div>
                    <div class="row border-bottom">
                        <div class="col"><strong>Payslip ID:</strong></div>
                        <div class="col">PS' . str_pad($record['id'], 6, '0', STR_PAD_LEFT) . '</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="info-section">
            <div class="section-title">EARNINGS & DEDUCTIONS</div>
            <div class="row">
                <div class="col">
                    <div class="text-bold">EARNINGS</div>';

    // Earnings
    $html .= '
                    <div class="row border-bottom">
                        <div class="col">Basic Pay:</div>
                        <div class="col text-right currency">₱ ' . number_format($record['basic_pay'], 2) . '</div>
                    </div>';

    if ($record['pay_type'] === 'Hourly') {
        $html .= '
                    <div class="row border-bottom">
                        <div class="col">Hourly Rate:</div>
                        <div class="col text-right currency">₱ ' . number_format($record['hourly_rate'], 2) . '</div>
                    </div>
                    <div class="row border-bottom">
                        <div class="col">Hours Worked:</div>
                        <div class="col text-right">' . $record['hours_worked'] . ' hrs</div>
                    </div>';
        if ($record['overtime_hours'] > 0) {
            $html .= '
                    <div class="row border-bottom">
                        <div class="col">Overtime Hours:</div>
                        <div class="col text-right">' . $record['overtime_hours'] . ' hrs</div>
                    </div>';
        }
    }

    $total_allowances = ($record['transport_allowance'] ?? 0) + ($record['meal_allowance'] ?? 0) +
        ($record['hazard_allowance'] ?? 0) + ($record['other_allowances'] ?? 0);

    if ($total_allowances > 0) {
        $html .= '
                    <div class="row border-bottom">
                        <div class="col">Total Allowances:</div>
                        <div class="col text-right currency">₱ ' . number_format($total_allowances, 2) . '</div>
                    </div>';
    }

    $html .= '
                </div>
                <div class="col">
                    <div class="text-bold">DEDUCTIONS</div>';

    // Deductions
    $deductions = [
        'SSS' => $record['sss_deduction'] ?? 0,
        'PhilHealth' => $record['philhealth_deduction'] ?? 0,
        'Pag-IBIG' => $record['pagibig_deduction'] ?? 0,
        'Withholding Tax' => $record['tax_deduction'] ?? 0,
        'Other Deductions' => $record['other_deductions'] ?? 0
    ];

    $has_deductions = false;
    foreach ($deductions as $label => $amount) {
        if ($amount > 0) {
            $has_deductions = true;
            $html .= '
                    <div class="row border-bottom">
                        <div class="col">' . $label . ':</div>
                        <div class="col text-right currency">₱ ' . number_format($amount, 2) . '</div>
                    </div>';
        }
    }

    if (!$has_deductions) {
        $html .= '
                    <div class="row border-bottom">
                        <div class="col text-center">No deductions</div>
                    </div>';
    }

    $html .= '
                </div>
            </div>
        </div>

        <div class="info-section">
            <div class="section-title">PAYMENT SUMMARY</div>
            <div class="summary">
                <div class="row">
                    <div class="col"><strong>Gross Pay:</strong></div>
                    <div class="col text-right currency text-bold">₱ ' . number_format($record['gross_pay'], 2) . '</div>
                </div>
                <div class="row">
                    <div class="col"><strong>Total Deductions:</strong></div>
                    <div class="col text-right currency">₱ ' . number_format($record['total_deductions'], 2) . '</div>
                </div>
            </div>
            <div class="net-pay">
                <div class="row">
                    <div class="col"><strong>NET PAY:</strong></div>
                    <div class="col text-right currency"><strong>₱ ' . number_format($record['net_pay'], 2) . '</strong></div>
                </div>
            </div>
        </div>
        
        <div class="footer">
            <div>This is a computer-generated payslip. No signature required.</div>
            <div>Generated on: ' . date('F j, Y g:i A') . '</div>
        </div>
    </body>
    </html>';

    // Set headers for PDF download
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="payslip_' . str_replace(' ', '_', $record['employee_name']) . '_' . date('Y-m-d') . '.pdf"');
    header('Cache-Control: private, max-age=0, must-revalidate');
    header('Pragma: public');

    // For now, we'll output HTML that can be printed as PDF
    // In a production environment, you would use a PDF library like Dompdf
    echo $html;
    exit;
}

// Error handling function
function showErrorPage($message)
{
    echo '<!DOCTYPE html>
    <html>
    <head>
        <title>Error - Payslip Generation</title>
        <style>
            body { font-family: Arial, sans-serif; margin: 50px; text-align: center; }
            .error-container { background: #f8d7da; color: #721c24; padding: 20px; border-radius: 5px; border: 1px solid #f5c6cb; }
            .error-icon { font-size: 48px; margin-bottom: 20px; }
            .btn { display: inline-block; padding: 10px 20px; background: #007bff; color: white; text-decoration: none; border-radius: 5px; margin-top: 20px; }
        </style>
    </head>
    <body>
        <div class="error-container">
            <div class="error-icon">⚠️</div>
            <h2>Payslip Generation Error</h2>
            <p>' . htmlspecialchars($message) . '</p>
            <a href="payslip-generator.php" class="btn">Return to Payslip Generator</a>
        </div>
    </body>
    </html>';
    exit;
}

// Fetch employees for dropdown
$employees = $conn->query("SELECT id, name, department FROM employees WHERE status = 'Active' ORDER BY name");

// Build the main query with filters
$where_conditions = [];

// Build filter conditions
if (isset($_GET['employee_id']) && !empty($_GET['employee_id'])) {
    $where_conditions[] = "sr.employee_id = " . intval($_GET['employee_id']);
}

if (isset($_GET['start_date']) && !empty($_GET['start_date'])) {
    $where_conditions[] = "sr.pay_period_start >= '" . $conn->real_escape_string($_GET['start_date']) . "'";
}

if (isset($_GET['end_date']) && !empty($_GET['end_date'])) {
    $where_conditions[] = "sr.pay_period_end <= '" . $conn->real_escape_string($_GET['end_date']) . "'";
}

if (isset($_GET['status']) && !empty($_GET['status'])) {
    $where_conditions[] = "sr.status = '" . $conn->real_escape_string($_GET['status']) . "'";
}

// Build WHERE clause
$where_clause = '';
if (!empty($where_conditions)) {
    $where_clause = "WHERE " . implode(" AND ", $where_conditions);
}

// Fetch salary records with filters
$sql = "
    SELECT sr.*, e.name as employee_name, e.department, e.employee_id as emp_code
    FROM salary_records sr 
    JOIN employees e ON sr.employee_id = e.id 
    $where_clause
    ORDER BY sr.pay_period_start DESC 
    LIMIT 50
";

$salary_records = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payslip Generation | HR System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f5f6fa;
            color: #333;
            line-height: 1.6;
        }

        body.dark-mode {
            background-color: #2d3748;
            color: #e0e0e0;
        }

        .main-content {
            padding: 20px;
            margin-left: 0;
        }

        .page-header {
            background: white;
            padding: 2rem;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }

        .dark-mode .page-header {
            background: #2d3748;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.3);
        }

        .page-title {
            font-size: 2rem;
            color: #2c3e50;
            margin-bottom: 0.5rem;
        }

        .dark-mode .page-title {
            color: #fff;
        }

        .page-subtitle {
            color: #7f8c8d;
            font-size: 1.1rem;
        }

        .dark-mode .page-subtitle {
            color: #bdc3c7;
        }

        .filters-container {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }

        .dark-mode .filters-container {
            background: #2d3748;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.3);
        }

        .filters-title {
            font-size: 1.3rem;
            color: #2c3e50;
            margin-bottom: 1rem;
        }

        .dark-mode .filters-title {
            color: #fff;
        }

        .filters-form {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            align-items: end;
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        .form-label {
            font-weight: 600;
            margin-bottom: 0.5rem;
            color: #2c3e50;
        }

        .dark-mode .form-label {
            color: #fff;
        }

        .form-select,
        .form-input {
            padding: 0.75rem;
            border: 2px solid #e0e0e0;
            border-radius: 5px;
            font-size: 1rem;
            background: white;
        }

        .dark-mode .form-select,
        .dark-mode .form-input {
            background: #4a5568;
            border-color: #555;
            color: #fff;
        }

        .filter-actions {
            display: flex;
            gap: 1rem;
        }

        .btn {
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 1rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s ease;
        }

        .btn-primary {
            background: #3498db;
            color: white;
        }

        .btn-primary:hover {
            background: #2980b9;
        }

        .btn-secondary {
            background: #95a5a6;
            color: white;
        }

        .btn-secondary:hover {
            background: #7f8c8d;
        }

        .btn-danger {
            background: #e74c3c;
            color: white;
            padding: 0.5rem 1rem;
            font-size: 0.9rem;
        }

        .btn-danger:hover {
            background: #c0392b;
        }

        .table-container {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }

        .dark-mode .table-container {
            background: #2d3748;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.3);
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
        }

        .data-table th {
            background: #34495e;
            color: white;
            padding: 1rem;
            text-align: left;
            font-weight: 600;
        }

        .dark-mode .data-table th {
            background: #1a252f;
        }

        .data-table td {
            padding: 1rem;
            border-bottom: 1px solid #e0e0e0;
        }

        .dark-mode .data-table td {
            border-bottom: 1px solid #4a5568;
        }

        .data-table tr:hover {
            background: #f8f9fa;
        }

        .dark-mode .data-table tr:hover {
            background: #4a5568;
        }

        .currency {
            font-family: 'Courier New', monospace;
            font-weight: 600;
        }

        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
        }

        .status-paid {
            background: #d4edda;
            color: #155724;
        }

        .status-pending {
            background: #fff3cd;
            color: #856404;
        }

        .status-processing {
            background: #cce7ff;
            color: #004085;
        }

        .dark-mode .status-paid {
            background: #155724;
            color: #d4edda;
        }

        .dark-mode .status-pending {
            background: #856404;
            color: #fff3cd;
        }

        .dark-mode .status-processing {
            background: #004085;
            color: #cce7ff;
        }

        .theme-toggle {
            position: fixed;
            top: 20px;
            right: 20px;
            background: #34495e;
            color: white;
            border: none;
            border-radius: 50%;
            width: 50px;
            height: 50px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.2);
            z-index: 1000;
        }

        @media (max-width: 768px) {
            .filters-form {
                grid-template-columns: 1fr;
            }

            .filter-actions {
                flex-direction: column;
            }

            .data-table {
                display: block;
                overflow-x: auto;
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
                    <i class="fas fa-file-invoice-dollar"></i>
                    Payslip Generation
                </h1>
                <p class="page-subtitle">Generate and manage employee payslips</p>
            </div>

            <!-- Filters Section -->
            <div class="filters-container">
                <div class="filters-header">
                    <h2 class="filters-title">
                        <i class="fas fa-filter"></i>
                        Filter Options
                    </h2>
                </div>
                <form method="GET" action="" class="filters-form">
                    <div class="form-group">
                        <label class="form-label">Employee</label>
                        <select name="employee_id" class="form-select">
                            <option value="">All Employees</option>
                            <?php
                            $employees_dropdown = $conn->query("SELECT id, name, department FROM employees WHERE status = 'Active' ORDER BY name");
                            while ($employee = $employees_dropdown->fetch_assoc()): ?>
                                <option value="<?php echo $employee['id']; ?>"
                                    <?php echo (isset($_GET['employee_id']) && $_GET['employee_id'] == $employee['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($employee['name']); ?> - <?php echo htmlspecialchars($employee['department']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Pay Period Start</label>
                        <input type="date" name="start_date" class="form-input"
                            value="<?php echo isset($_GET['start_date']) ? $_GET['start_date'] : ''; ?>">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Pay Period End</label>
                        <input type="date" name="end_date" class="form-input"
                            value="<?php echo isset($_GET['end_date']) ? $_GET['end_date'] : ''; ?>">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="">All Status</option>
                            <option value="Paid" <?php echo (isset($_GET['status']) && $_GET['status'] == 'Paid') ? 'selected' : ''; ?>>Paid</option>
                            <option value="Pending" <?php echo (isset($_GET['status']) && $_GET['status'] == 'Pending') ? 'selected' : ''; ?>>Pending</option>
                            <option value="Processing" <?php echo (isset($_GET['status']) && $_GET['status'] == 'Processing') ? 'selected' : ''; ?>>Processing</option>
                        </select>
                    </div>

                    <div class="filter-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search"></i>
                            Apply Filters
                        </button>
                        <a href="payslip-generator.php" class="btn btn-secondary">
                            <i class="fas fa-redo"></i>
                            Reset
                        </a>
                    </div>
                </form>
            </div>

            <!-- Table Section -->
            <div class="table-container">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Department</th>
                            <th>Pay Period</th>
                            <th>Pay Type</th>
                            <th>Gross Pay</th>
                            <th>Deductions</th>
                            <th>Net Pay</th>
                            <th>Status</th>
                            <th>Payment Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($salary_records->num_rows > 0): ?>
                            <?php while ($record = $salary_records->fetch_assoc()): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($record['employee_name']); ?></strong>
                                        <br>
                                        <small style="color: #6c757d;">ID: <?php echo htmlspecialchars($record['emp_code']); ?></small>
                                    </td>
                                    <td><?php echo htmlspecialchars($record['department']); ?></td>
                                    <td>
                                        <?php echo date('M j, Y', strtotime($record['pay_period_start'])); ?>
                                        to
                                        <?php echo date('M j, Y', strtotime($record['pay_period_end'])); ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($record['pay_type']); ?></td>
                                    <td class="currency">₱ <?php echo number_format($record['gross_pay'], 2); ?></td>
                                    <td class="currency">₱ <?php echo number_format($record['total_deductions'], 2); ?></td>
                                    <td class="currency">
                                        <strong>₱ <?php echo number_format($record['net_pay'], 2); ?></strong>
                                    </td>
                                    <td>
                                        <span class="status-badge status-<?php echo strtolower($record['status']); ?>">
                                            <?php echo htmlspecialchars($record['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php echo $record['payment_date'] ? date('M j, Y', strtotime($record['payment_date'])) : 'Pending'; ?>
                                    </td>
                                    <td>
                                        <a href="?generate_pdf=1&record_id=<?php echo $record['id']; ?>" target="_blank"
                                            class="btn btn-danger" title="Generate PDF">
                                            <i class="fas fa-file-pdf"></i> PDF
                                        </a>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="10" style="text-align: center; padding: 2rem;">
                                    <i class="fas fa-inbox" style="font-size: 3rem; color: #6c757d; margin-bottom: 1rem;"></i>
                                    <p>No payslip records found.</p>
                                    <?php if (!empty($where_conditions)): ?>
                                        <p class="page-subtitle">Try adjusting your filters</p>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        function toggleTheme() {
            window.location.href = '?toggle_theme=1';
        }
    </script>
</body>

</html>