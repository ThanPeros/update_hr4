<?php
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
    header('Location: ' . $current_url);
    exit;
}

$currentTheme = $_SESSION['theme'];

include '../config/db.php';

// Create contracts table if it doesn't exist (modified to match your schema)
$create_table_sql = "CREATE TABLE IF NOT EXISTS contracts (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    employee_id INT(6) UNSIGNED NOT NULL,
    contract_type VARCHAR(50) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    salary DECIMAL(10,2) NOT NULL,
    status ENUM('Active', 'Expired', 'Renewed', 'Terminated') DEFAULT 'Active',
    renewal_count INT(11) DEFAULT 0,
    previous_contract_id INT(11) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
)";

if (!$conn->query($create_table_sql)) {
    // Table might already exist, continue without error
}

// Fetch employees for dropdowns
$employees_sql = "SELECT id, name, department, employment_status FROM employees WHERE status = 'Active' ORDER BY name";
$employees_result = $conn->query($employees_sql);
$employees = [];
while ($row = $employees_result->fetch_assoc()) {
    $employees[] = $row;
}

// Handle form submissions
$message = '';
$message_type = '';

// Add Contract - AUTOMATICALLY UPDATE EMPLOYEE INFORMATION
if (isset($_POST['add_contract'])) {
    $employee_id = $conn->real_escape_string($_POST['employee_id']);
    $contract_type = $conn->real_escape_string($_POST['contract_type']);
    $start_date = $conn->real_escape_string($_POST['start_date']);
    $end_date = $conn->real_escape_string($_POST['end_date']);
    $salary = $conn->real_escape_string($_POST['salary']);

    // Also update the employee's employment_status and salary
    $update_employee_sql = "UPDATE employees SET employment_status = '$contract_type', salary = '$salary' WHERE id = '$employee_id'";

    if ($conn->query($update_employee_sql) === TRUE) {
        $sql = "INSERT INTO contracts (employee_id, contract_type, start_date, end_date, salary, status) 
                VALUES ('$employee_id', '$contract_type', '$start_date', '$end_date', '$salary', 'Active')";

        if ($conn->query($sql) === TRUE) {
            $message = "Contract added successfully and employee information updated!";
            $message_type = "success";
        } else {
            $message = "Error adding contract: " . $conn->error;
            $message_type = "error";
        }
    } else {
        $message = "Error updating employee information: " . $conn->error;
        $message_type = "error";
    }
}

// Renew Contract - AUTOMATICALLY UPDATE EMPLOYEE INFORMATION
if (isset($_POST['renew_contract'])) {
    $contract_id = $conn->real_escape_string($_POST['contract_id']);
    $new_end_date = $conn->real_escape_string($_POST['new_end_date']);
    $new_salary = $conn->real_escape_string($_POST['new_salary']);

    // Get current contract details
    $current_sql = "SELECT * FROM contracts WHERE id = '$contract_id'";
    $current_result = $conn->query($current_sql);

    if ($current_result->num_rows > 0) {
        $current_contract = $current_result->fetch_assoc();

        // Update employee's salary and employment status
        $update_employee_sql = "UPDATE employees SET salary = '$new_salary', employment_status = '{$current_contract['contract_type']}' WHERE id = '{$current_contract['employee_id']}'";

        if ($conn->query($update_employee_sql) === TRUE) {
            // Update old contract status
            $update_sql = "UPDATE contracts SET status = 'Renewed' WHERE id = '$contract_id'";
            $conn->query($update_sql);

            // Create new contract
            $renewal_count = $current_contract['renewal_count'] + 1;
            $insert_sql = "INSERT INTO contracts (employee_id, contract_type, start_date, end_date, salary, status, renewal_count, previous_contract_id) 
                          VALUES ('{$current_contract['employee_id']}', '{$current_contract['contract_type']}', 
                                  '$new_end_date', '$new_end_date', '$new_salary', 'Active', 
                                  '$renewal_count', '$contract_id')";

            if ($conn->query($insert_sql) === TRUE) {
                $message = "Contract renewed successfully and employee salary updated!";
                $message_type = "success";
            } else {
                $message = "Error renewing contract: " . $conn->error;
                $message_type = "error";
            }
        } else {
            $message = "Error updating employee salary: " . $conn->error;
            $message_type = "error";
        }
    }
}

// Terminate Contract - AUTOMATICALLY UPDATE EMPLOYEE INFORMATION
if (isset($_POST['terminate_contract'])) {
    $contract_id = $conn->real_escape_string($_POST['contract_id']);
    $termination_reason = $conn->real_escape_string($_POST['termination_reason']);

    // Get employee ID before terminating
    $employee_sql = "SELECT employee_id FROM contracts WHERE id = '$contract_id'";
    $employee_result = $conn->query($employee_sql);
    if ($employee_result->num_rows > 0) {
        $employee_data = $employee_result->fetch_assoc();
        $employee_id = $employee_data['employee_id'];

        // Update employee status to Inactive and employment status to Terminated
        $update_employee_sql = "UPDATE employees SET status = 'Inactive', employment_status = 'Terminated' WHERE id = '$employee_id'";
        if ($conn->query($update_employee_sql) === TRUE) {
            $sql = "UPDATE contracts SET status = 'Terminated' WHERE id = '$contract_id'";

            if ($conn->query($sql) === TRUE) {
                $message = "Contract terminated successfully and employee status updated!";
                $message_type = "success";
            } else {
                $message = "Error terminating contract: " . $conn->error;
                $message_type = "error";
            }
        } else {
            $message = "Error updating employee status: " . $conn->error;
            $message_type = "error";
        }
    }
}

// Fetch contracts with employee details
$contracts_sql = "SELECT c.*, e.name as employee_name, e.department, e.employment_status as emp_status, e.salary as emp_salary
                  FROM contracts c 
                  JOIN employees e ON c.employee_id = e.id 
                  ORDER BY c.end_date ASC, c.status";
$contracts_result = $conn->query($contracts_sql);

// Calculate contract statistics and alerts
$today = date('Y-m-d');
$thirty_days_later = date('Y-m-d', strtotime('+30 days'));

$stats_sql = "SELECT 
                COUNT(*) as total_contracts,
                COUNT(CASE WHEN status = 'Active' THEN 1 END) as active_contracts,
                COUNT(CASE WHEN status = 'Expired' THEN 1 END) as expired_contracts,
                COUNT(CASE WHEN status = 'Renewed' THEN 1 END) as renewed_contracts,
                COUNT(CASE WHEN status = 'Terminated' THEN 1 END) as terminated_contracts,
                COUNT(CASE WHEN end_date BETWEEN '$today' AND '$thirty_days_later' AND status = 'Active' THEN 1 END) as expiring_soon
              FROM contracts";
$stats_result = $conn->query($stats_sql);
$stats = $stats_result->fetch_assoc();

// Get contracts expiring soon for alerts
$alerts_sql = "SELECT c.*, e.name as employee_name 
               FROM contracts c 
               JOIN employees e ON c.employee_id = e.id 
               WHERE c.end_date BETWEEN '$today' AND '$thirty_days_later' 
               AND c.status = 'Active' 
               ORDER BY c.end_date ASC";
$alerts_result = $conn->query($alerts_sql);

// Close connection
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contract Management | HR System</title>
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

        /* Alert Styles */
        .alert-container {
            padding: 0 1.5rem;
        }

        .alert {
            padding: 1rem;
            margin-bottom: 1rem;
            border-radius: var(--border-radius);
            border-left: 4px solid;
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .alert-warning {
            background: #fff3cd;
            border-color: var(--warning-color);
            color: #856404;
        }

        body.dark-mode .alert-warning {
            background: #453411;
            color: #f6e05e;
        }

        .alert-danger {
            background: #f8d7da;
            border-color: var(--danger-color);
            color: #721c24;
        }

        body.dark-mode .alert-danger {
            background: #742a2a;
            color: #feb2b2;
        }

        .alert-icon {
            font-size: 1.5rem;
        }

        .alert-content {
            flex: 1;
        }

        .alert-title {
            font-weight: 600;
            margin-bottom: 0.25rem;
        }

        .alert-list {
            list-style: none;
            margin-top: 0.5rem;
        }

        .alert-list li {
            padding: 0.25rem 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .alert-action {
            margin-left: 1rem;
        }

        /* Message Styles */
        .message {
            padding: 1rem;
            margin: 1rem 1.5rem;
            border-radius: var(--border-radius);
            font-weight: 600;
            animation: slideIn 0.3s ease-out;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        @keyframes slideIn {
            from {
                transform: translateY(-20px);
                opacity: 0;
            }

            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .message.success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        body.dark-mode .message.success {
            background: #22543d;
            color: #9ae6b4;
            border-color: #2d5a42;
        }

        .message.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        body.dark-mode .message.error {
            background: #742a2a;
            color: #feb2b2;
            border-color: #823434;
        }

        .message.info {
            background: #d1ecf1;
            color: #0c5460;
            border: 1px solid #bee5eb;
        }

        body.dark-mode .message.info {
            background: #1a4a52;
            color: #a8e6f1;
            border-color: #1f5a63;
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
            animation: fadeIn 0.3s ease-out;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
            }

            to {
                opacity: 1;
            }
        }

        .modal-content {
            background: white;
            border-radius: var(--border-radius);
            padding: 2rem;
            width: 90%;
            max-width: 600px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: var(--shadow);
            animation: slideUp 0.3s ease-out;
        }

        @keyframes slideUp {
            from {
                transform: translateY(50px);
                opacity: 0;
            }

            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        body.dark-mode .modal-content {
            background: var(--dark-card);
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid #e3e6f0;
        }

        body.dark-mode .modal-header {
            border-bottom: 1px solid #4a5568;
        }

        .modal-title {
            font-size: 1.25rem;
            font-weight: 600;
        }

        .close-btn {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: #6c757d;
            transition: color 0.3s;
        }

        .close-btn:hover {
            color: #dc3545;
        }

        body.dark-mode .close-btn {
            color: #a0aec0;
        }

        body.dark-mode .close-btn:hover {
            color: #feb2b2;
        }

        .form-group {
            margin-bottom: 1rem;
        }

        .form-label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
        }

        .form-input,
        .form-select,
        .form-textarea {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #e3e6f0;
            border-radius: var(--border-radius);
            font-size: 1rem;
            transition: border-color 0.3s, box-shadow 0.3s;
        }

        .form-input:focus,
        .form-select:focus,
        .form-textarea:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(78, 115, 223, 0.1);
        }

        body.dark-mode .form-input,
        body.dark-mode .form-select,
        body.dark-mode .form-textarea {
            background: #2d3748;
            border-color: #4a5568;
            color: white;
        }

        body.dark-mode .form-input:focus,
        body.dark-mode .form-select:focus,
        body.dark-mode .form-textarea:focus {
            border-color: #63b3ed;
            box-shadow: 0 0 0 3px rgba(99, 179, 237, 0.1);
        }

        .form-actions {
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
            margin-top: 1.5rem;
            padding-top: 1rem;
            border-top: 1px solid #e3e6f0;
        }

        body.dark-mode .form-actions {
            border-top: 1px solid #4a5568;
        }

        .btn {
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: var(--border-radius);
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }

        .btn-primary {
            background: var(--primary-color);
            color: white;
        }

        .btn-primary:hover {
            background: #2e59d9;
        }

        .btn-warning {
            background: var(--warning-color);
            color: #212529;
        }

        .btn-warning:hover {
            background: #e0a800;
        }

        .btn-danger {
            background: var(--danger-color);
            color: white;
        }

        .btn-danger:hover {
            background: #c82333;
        }

        .btn-success {
            background: var(--success-color);
            color: white;
        }

        .btn-success:hover {
            background: #17a673;
        }

        .btn-secondary {
            background: #6c757d;
            color: white;
        }

        .btn-secondary:hover {
            background: #5a6268;
        }

        .btn-sm {
            padding: 0.5rem 1rem;
            font-size: 0.9rem;
        }

        /* Contract status badges */
        .status-badge {
            padding: 0.4rem 0.8rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-active {
            background: #d4edda;
            color: #155724;
        }

        body.dark-mode .status-active {
            background: #22543d;
            color: #9ae6b4;
        }

        .status-expired {
            background: #f8d7da;
            color: #721c24;
        }

        body.dark-mode .status-expired {
            background: #742a2a;
            color: #feb2b2;
        }

        .status-renewed {
            background: #d1ecf1;
            color: #0c5460;
        }

        body.dark-mode .status-renewed {
            background: #2c5282;
            color: #90cdf4;
        }

        .status-terminated {
            background: #e2e3e5;
            color: #383d41;
        }

        body.dark-mode .status-terminated {
            background: #4a5568;
            color: #a0aec0;
        }

        .expiry-badge {
            background: #fff3cd;
            color: #856404;
            animation: pulse 2s infinite;
        }

        body.dark-mode .expiry-badge {
            background: #744210;
            color: #f6e05e;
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

        .theme-toggle-btn:hover {
            background: #e9ecef;
            transform: translateY(-2px);
        }

        body.dark-mode .theme-toggle-btn {
            background: #2d3748;
            border-color: #4a5568;
            color: white;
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
            animation: fadeIn 0.5s ease-out;
        }

        body.dark-mode .content-area {
            background: var(--dark-card);
        }

        /* Page Header */
        .page-header {
            padding: 1.5rem;
            border-bottom: 1px solid #e3e6f0;
            background: #f8f9fc;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
        }

        body.dark-mode .page-header {
            background: #2d3748;
            border-bottom: 1px solid #4a5568;
        }

        .page-title {
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .page-subtitle {
            color: #6c757d;
            font-size: 0.9rem;
        }

        body.dark-mode .page-subtitle {
            color: #a0aec0;
        }

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 10px;
            margin-top: 10px;
        }

        .action-btn {
            padding: 10px 20px;
            border: none;
            border-radius: var(--border-radius);
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.9rem;
        }

        .action-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }

        .action-btn.add {
            background-color: #28a745;
            color: white;
        }

        .action-btn.add:hover {
            background-color: #218838;
        }

        /* Statistics Cards */
        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            padding: 1.5rem;
        }

        .stat-card {
            background: white;
            border-radius: var(--border-radius);
            padding: 1.5rem;
            box-shadow: var(--shadow);
            border-left: 4px solid var(--primary-color);
            transition: transform 0.3s, box-shadow 0.3s;
            cursor: pointer;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
        }

        body.dark-mode .stat-card {
            background: #2d3748;
        }

        .stat-card.primary {
            border-left-color: #4e73df;
        }

        .stat-card.warning {
            border-left-color: var(--warning-color);
        }

        .stat-card.danger {
            border-left-color: var(--danger-color);
        }

        .stat-card.success {
            border-left-color: var(--success-color);
        }

        .stat-value {
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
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

        /* Table Styles */
        .table-container {
            padding: 0 1.5rem 1.5rem;
        }

        .contracts-table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            border-radius: var(--border-radius);
            overflow: hidden;
            box-shadow: var(--shadow);
        }

        body.dark-mode .contracts-table {
            background: #2d3748;
        }

        .contracts-table th {
            background: #f8f9fc;
            padding: 1rem;
            text-align: left;
            font-weight: 600;
            color: #4e73df;
            border-bottom: 2px solid #e3e6f0;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-size: 0.8rem;
        }

        body.dark-mode .contracts-table th {
            background: #2d3748;
            color: #63b3ed;
            border-bottom: 2px solid #4a5568;
        }

        .contracts-table td {
            padding: 1rem;
            border-bottom: 1px solid #e3e6f0;
            transition: background-color 0.3s;
        }

        body.dark-mode .contracts-table td {
            border-bottom: 1px solid #4a5568;
        }

        .contracts-table tr:hover {
            background: #f8f9fc;
        }

        body.dark-mode .contracts-table tr:hover {
            background: #2d3748;
        }

        .action-cell {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        /* Currency formatting */
        .currency {
            font-family: 'Courier New', monospace;
            font-weight: 600;
        }

        /* Info Box */
        .info-box {
            background: #e7f3ff;
            border: 1px solid #b3d9ff;
            border-radius: var(--border-radius);
            padding: 1rem;
            margin: 1rem 1.5rem;
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        body.dark-mode .info-box {
            background: #1a365d;
            border-color: #2d3748;
            color: #90cdf4;
        }

        .info-icon {
            font-size: 1.5rem;
            color: #1890ff;
        }

        body.dark-mode .info-icon {
            color: #63b3ed;
        }

        /* Responsive */
        @media(max-width:768px) {
            .main-content {
                padding: 1rem;
            }

            .stats-container {
                grid-template-columns: 1fr;
            }

            .contracts-table {
                display: block;
                overflow-x: auto;
            }

            .page-header {
                flex-direction: column;
                align-items: flex-start;
            }

            .action-buttons {
                width: 100%;
                justify-content: space-between;
            }

            .action-btn {
                flex: 1;
                justify-content: center;
            }

            .action-cell {
                flex-direction: column;
            }

            .alert {
                flex-direction: column;
                align-items: flex-start;
            }

            .alert-action {
                margin-left: 0;
                margin-top: 1rem;
            }
        }

        @media(max-width:480px) {
            .main-content {
                padding: 0.8rem;
            }

            .page-header {
                padding: 1rem;
            }

            .stats-container,
            .table-container {
                padding: 1rem;
            }

            .action-buttons {
                flex-direction: column;
            }

            .modal-content {
                padding: 1rem;
                margin: 1rem;
            }

            .form-actions {
                flex-direction: column;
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
            <!-- Messages -->
            <?php if ($message): ?>
                <div class="message <?php echo $message_type; ?>">
                    <i class="fas fa-<?php
                                        echo $message_type === 'success' ? 'check-circle' : ($message_type === 'error' ? 'exclamation-circle' : 'info-circle');
                                        ?>"></i>
                    <?php echo $message; ?>
                </div>
            <?php endif; ?>

            <!-- Information Box -->
            <div class="info-box">
                <div class="info-icon">
                    <i class="fas fa-info-circle"></i>
                </div>
                <div>
                    <strong>Automatic Employee Updates</strong>
                    <p>Any changes made to contracts will automatically update the corresponding employee information including employment status and salary.</p>
                </div>
            </div>

            <!-- Contract Expiry Alerts -->
            <?php if ($alerts_result->num_rows > 0): ?>
                <div class="alert-container">
                    <div class="alert alert-warning">
                        <div class="alert-icon">
                            <i class="fas fa-exclamation-triangle"></i>
                        </div>
                        <div class="alert-content">
                            <div class="alert-title">Contract Expiry Alerts</div>
                            <p>The following contracts are expiring within 30 days:</p>
                            <ul class="alert-list">
                                <?php while ($alert = $alerts_result->fetch_assoc()):
                                    $days_remaining = floor((strtotime($alert['end_date']) - strtotime($today)) / (60 * 60 * 24));
                                ?>
                                    <li>
                                        <span><?php echo htmlspecialchars($alert['employee_name']); ?> (Expires: <?php echo date('M j, Y', strtotime($alert['end_date'])); ?>) - <?php echo $days_remaining; ?> days remaining</span>
                                        <span class="alert-action">
                                            <button class="btn btn-warning btn-sm" onclick="renewContract(<?php echo $alert['id']; ?>)">
                                                <i class="fas fa-sync-alt"></i> Renew
                                            </button>
                                        </span>
                                    </li>
                                <?php endwhile; ?>
                            </ul>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Page Header -->
            <div class="page-header">
                <div>
                    <h1 class="page-title">Contract Management</h1>
                    <p class="page-subtitle">Manage employee contracts, track expiry dates, and handle renewals</p>
                </div>
                <div class="action-buttons">
                    <button class="action-btn add" onclick="openAddModal()">
                        <i class="fas fa-plus"></i> Update New Contract
                    </button>
                </div>
            </div>

            <!-- Statistics Cards -->
            <div class="stats-container">
                <div class="stat-card primary">
                    <div class="stat-value"><?php echo $stats['total_contracts']; ?></div>
                    <div class="stat-label">Total Contracts</div>
                </div>
                <div class="stat-card success">
                    <div class="stat-value"><?php echo $stats['active_contracts']; ?></div>
                    <div class="stat-label">Active Contracts</div>
                </div>
                <div class="stat-card warning">
                    <div class="stat-value"><?php echo $stats['expiring_soon']; ?></div>
                    <div class="stat-label">Expiring Soon</div>
                </div>
                <div class="stat-card danger">
                    <div class="stat-value"><?php echo $stats['expired_contracts']; ?></div>
                    <div class="stat-label">Expired Contracts</div>
                </div>
            </div>

            <!-- Contracts Table -->
            <div class="table-container">
                <table class="contracts-table">
                    <thead>
                        <tr>
                            <th>Contract ID</th>
                            <th>Employee</th>
                            <th>Department</th>
                            <th>Contract Type</th>
                            <th>Start Date</th>
                            <th>End Date</th>
                            <th>Salary</th>
                            <th>Renewals</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($contracts_result->num_rows > 0): ?>
                            <?php while ($contract = $contracts_result->fetch_assoc()):
                                $is_expiring_soon = ($contract['end_date'] >= $today && $contract['end_date'] <= $thirty_days_later && $contract['status'] == 'Active');
                                $is_expired = ($contract['end_date'] < $today && $contract['status'] == 'Active');
                            ?>
                                <tr>
                                    <td>#<?php echo $contract['id']; ?></td>
                                    <td>
                                        <div><?php echo htmlspecialchars($contract['employee_name']); ?></div>
                                        <small style="color: #6c757d;">Emp Status: <?php echo $contract['emp_status']; ?></small>
                                    </td>
                                    <td><?php echo htmlspecialchars($contract['department']); ?></td>
                                    <td><?php echo htmlspecialchars($contract['contract_type']); ?></td>
                                    <td><?php echo date('M j, Y', strtotime($contract['start_date'])); ?></td>
                                    <td>
                                        <?php if ($is_expiring_soon): ?>
                                            <span class="expiry-badge status-badge" title="Expiring soon!">
                                                <i class="fas fa-clock"></i>
                                                <?php echo date('M j, Y', strtotime($contract['end_date'])); ?>
                                            </span>
                                        <?php else: ?>
                                            <?php echo date('M j, Y', strtotime($contract['end_date'])); ?>
                                        <?php endif; ?>
                                    </td>
                                    <td class="currency">₱<?php echo number_format($contract['salary'], 2); ?></td>
                                    <td><?php echo $contract['renewal_count']; ?></td>
                                    <td>
                                        <?php
                                        $status_class = '';
                                        switch ($contract['status']) {
                                            case 'Active':
                                                $status_class = $is_expired ? 'status-expired' : 'status-active';
                                                break;
                                            case 'Expired':
                                                $status_class = 'status-expired';
                                                break;
                                            case 'Renewed':
                                                $status_class = 'status-renewed';
                                                break;
                                            case 'Terminated':
                                                $status_class = 'status-terminated';
                                                break;
                                        }
                                        ?>
                                        <span class="status-badge <?php echo $status_class; ?>">
                                            <?php if ($contract['status'] == 'Active'): ?>
                                                <i class="fas fa-check-circle"></i>
                                            <?php elseif ($contract['status'] == 'Expired'): ?>
                                                <i class="fas fa-times-circle"></i>
                                            <?php elseif ($contract['status'] == 'Renewed'): ?>
                                                <i class="fas fa-sync-alt"></i>
                                            <?php elseif ($contract['status'] == 'Terminated'): ?>
                                                <i class="fas fa-ban"></i>
                                            <?php endif; ?>
                                            <?php echo $contract['status']; ?>
                                            <?php if ($is_expired) echo ' (Expired)'; ?>
                                        </span>
                                    </td>
                                    <td class="action-cell">
                                        <button class="btn btn-primary btn-sm" onclick="viewContract(<?php echo $contract['id']; ?>)">
                                            <i class="fas fa-eye"></i> View
                                        </button>
                                        <?php if ($contract['status'] == 'Active' && !$is_expired): ?>
                                            <button class="btn btn-warning btn-sm" onclick="renewContract(<?php echo $contract['id']; ?>)">
                                                <i class="fas fa-sync-alt"></i> Renew
                                            </button>
                                            <button class="btn btn-danger btn-sm" onclick="terminateContract(<?php echo $contract['id']; ?>)">
                                                <i class="fas fa-times"></i> Terminate
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="10" style="text-align: center; padding: 2rem;">
                                    <i class="fas fa-file-contract" style="font-size: 3rem; color: #6c757d; margin-bottom: 1rem;"></i>
                                    <p>No contracts found. Add your first contract to get started.</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Add Contract Modal -->
    <div id="addModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Add New Contract</h3>
                <button class="close-btn" onclick="closeAddModal()">&times;</button>
            </div>
            <form method="POST" action="">
                <div class="form-group">
                    <label class="form-label">Employee</label>
                    <select class="form-select" name="employee_id" required>
                        <option value="">Select Employee</option>
                        <?php foreach ($employees as $employee): ?>
                            <option value="<?php echo $employee['id']; ?>">
                                <?php echo htmlspecialchars($employee['name']); ?> - <?php echo htmlspecialchars($employee['department']); ?> (<?php echo $employee['employment_status']; ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Contract Type</label>
                    <select class="form-select" name="contract_type" required>
                        <option value="Regular">Regular</option>
                        <option value="Probationary">Probationary</option>
                        <option value="Contract">Contract</option>
                        <option value="Project-Based">Project-Based</option>
                        <option value="Seasonal">Seasonal</option>
                        <option value="Intern">Intern</option>
                        <option value="Trainee">Trainee</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Start Date</label>
                    <input type="date" class="form-input" name="start_date" required>
                </div>
                <div class="form-group">
                    <label class="form-label">End Date</label>
                    <input type="date" class="form-input" name="end_date" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Salary (₱)</label>
                    <input type="number" class="form-input" name="salary" step="0.01" min="0" placeholder="Enter amount in Philippine Peso" required>
                </div>
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeAddModal()">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                    <button type="submit" class="btn btn-primary" name="add_contract">
                        <i class="fas fa-plus"></i> Add Contract
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Renew Contract Modal -->
    <div id="renewModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Renew Contract</h3>
                <button class="close-btn" onclick="closeRenewModal()">&times;</button>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="contract_id" id="renew_contract_id">
                <div class="form-group">
                    <label class="form-label">New End Date</label>
                    <input type="date" class="form-input" name="new_end_date" required>
                </div>
                <div class="form-group">
                    <label class="form-label">New Salary (₱)</label>
                    <input type="number" class="form-input" name="new_salary" step="0.01" min="0" placeholder="Enter amount in Philippine Peso" required>
                </div>
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeRenewModal()">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                    <button type="submit" class="btn btn-warning" name="renew_contract">
                        <i class="fas fa-sync-alt"></i> Renew Contract
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Terminate Contract Modal -->
    <div id="terminateModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Terminate Contract</h3>
                <button class="close-btn" onclick="closeTerminateModal()">&times;</button>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="contract_id" id="terminate_contract_id">
                <div class="form-group">
                    <label class="form-label">Reason for Termination</label>
                    <textarea class="form-textarea" name="termination_reason" rows="3" placeholder="Enter reason for termination..." required></textarea>
                </div>
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeTerminateModal()">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                    <button type="submit" class="btn btn-danger" name="terminate_contract">
                        <i class="fas fa-times"></i> Terminate Contract
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Modal functions
        function openAddModal() {
            document.getElementById('addModal').style.display = 'flex';
            document.body.style.overflow = 'hidden';
            // Set default end date to 1 year from now
            const startDateInput = document.querySelector('input[name="start_date"]');
            const endDateInput = document.querySelector('input[name="end_date"]');
            const today = new Date().toISOString().split('T')[0];
            const oneYearLater = new Date();
            oneYearLater.setFullYear(oneYearLater.getFullYear() + 1);
            const oneYearLaterStr = oneYearLater.toISOString().split('T')[0];

            startDateInput.value = today;
            endDateInput.value = oneYearLaterStr;
        }

        function closeAddModal() {
            document.getElementById('addModal').style.display = 'none';
            document.body.style.overflow = 'auto';
        }

        function renewContract(contractId) {
            document.getElementById('renew_contract_id').value = contractId;
            document.body.style.overflow = 'hidden';
            // Set default renewal date to 1 year from today
            const oneYearLater = new Date();
            oneYearLater.setFullYear(oneYearLater.getFullYear() + 1);
            const oneYearLaterStr = oneYearLater.toISOString().split('T')[0];
            document.querySelector('input[name="new_end_date"]').value = oneYearLaterStr;
            document.getElementById('renewModal').style.display = 'flex';
        }

        function closeRenewModal() {
            document.getElementById('renewModal').style.display = 'none';
            document.body.style.overflow = 'auto';
        }

        function terminateContract(contractId) {
            document.getElementById('terminate_contract_id').value = contractId;
            document.body.style.overflow = 'hidden';
            document.getElementById('terminateModal').style.display = 'flex';
        }

        function closeTerminateModal() {
            document.getElementById('terminateModal').style.display = 'none';
            document.body.style.overflow = 'auto';
        }

        function viewContract(contractId) {
            alert('View contract details for ID: ' + contractId + '\n\nIn a complete implementation, this would show detailed contract information including renewal history.');
        }

        // Close modals when clicking outside
        window.onclick = function(event) {
            const modals = document.querySelectorAll('.modal');
            modals.forEach(modal => {
                if (event.target === modal) {
                    modal.style.display = 'none';
                    document.body.style.overflow = 'auto';
                }
            });
        }

        // Close modals with Escape key
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                const modals = document.querySelectorAll('.modal');
                modals.forEach(modal => {
                    if (modal.style.display === 'flex') {
                        modal.style.display = 'none';
                        document.body.style.overflow = 'auto';
                    }
                });
            }
        });

        // Auto-hide messages after 5 seconds
        setTimeout(() => {
            const messages = document.querySelectorAll('.message');
            messages.forEach(message => {
                message.style.display = 'none';
            });
        }, 5000);

        // Date validation
        document.addEventListener('DOMContentLoaded', function() {
            const startDateInput = document.querySelector('input[name="start_date"]');
            const endDateInput = document.querySelector('input[name="end_date"]');

            if (startDateInput && endDateInput) {
                startDateInput.addEventListener('change', function() {
                    if (endDateInput.value && this.value > endDateInput.value) {
                        endDateInput.value = this.value;
                    }
                });

                endDateInput.addEventListener('change', function() {
                    if (startDateInput.value && this.value < startDateInput.value) {
                        alert('End date cannot be before start date!');
                        this.value = startDateInput.value;
                    }
                });
            }
        });

        // Format salary inputs with Philippine Peso formatting
        document.addEventListener('DOMContentLoaded', function() {
            const salaryInputs = document.querySelectorAll('input[name="salary"], input[name="new_salary"]');

            salaryInputs.forEach(input => {
                input.addEventListener('focus', function() {
                    this.placeholder = '0.00';
                });

                input.addEventListener('blur', function() {
                    if (this.value) {
                        this.value = parseFloat(this.value).toFixed(2);
                    }
                });
            });
        });

        // Add hover effects to table rows
        document.addEventListener('DOMContentLoaded', function() {
            const tableRows = document.querySelectorAll('.contracts-table tbody tr');
            tableRows.forEach(row => {
                row.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateX(5px)';
                });
                row.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateX(0)';
                });
            });
        });
    </script>
</body>

</html>