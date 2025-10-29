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
// Create position_history table if it doesn't exist
$create_table_sql = "CREATE TABLE IF NOT EXISTS position_history (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    employee_id INT(6) UNSIGNED NOT NULL,
    previous_department VARCHAR(50) NOT NULL,
    new_department VARCHAR(50) NOT NULL,
    previous_job_title VARCHAR(50) NOT NULL,
    new_job_title VARCHAR(50) NOT NULL,
    previous_salary DECIMAL(10,2) NOT NULL,
    new_salary DECIMAL(10,2) NOT NULL,
    previous_supervisor VARCHAR(50) DEFAULT NULL,
    new_supervisor VARCHAR(50) DEFAULT NULL,
    change_type ENUM('Promotion', 'Transfer', 'Demotion', 'Lateral Move') NOT NULL,
    change_date DATE NOT NULL,
    effective_date DATE NOT NULL,
    reason TEXT,
    approved_by VARCHAR(50) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
)";

if (!$conn->query($create_table_sql)) {
    // Table might already exist, continue without error
}

// Create supervisors table if it doesn't exist
$create_supervisors_table = "CREATE TABLE IF NOT EXISTS supervisors (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    employee_id INT(6) UNSIGNED NOT NULL,
    supervisor_id INT(6) UNSIGNED NOT NULL,
    department VARCHAR(50) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE DEFAULT NULL,
    is_current BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    FOREIGN KEY (supervisor_id) REFERENCES employees(id) ON DELETE CASCADE
)";

if (!$conn->query($create_supervisors_table)) {
    // Table might already exist, continue without error
}

// Handle form submissions
$message = '';
$message_type = '';

// Add Position Change
if (isset($_POST['add_position_change'])) {
    $employee_id = $conn->real_escape_string($_POST['employee_id']);
    $new_department = $conn->real_escape_string($_POST['new_department']);
    $new_job_title = $conn->real_escape_string($_POST['new_job_title']);
    $new_salary = $conn->real_escape_string($_POST['new_salary']);
    $new_supervisor = $conn->real_escape_string($_POST['new_supervisor']);
    $change_type = $conn->real_escape_string($_POST['change_type']);
    $change_date = $conn->real_escape_string($_POST['change_date']);
    $effective_date = $conn->real_escape_string($_POST['effective_date']);
    $reason = $conn->real_escape_string($_POST['reason']);
    $approved_by = $conn->real_escape_string($_POST['approved_by']);

    // Get current employee details
    $current_sql = "SELECT department, job_title, salary FROM employees WHERE id = '$employee_id'";
    $current_result = $conn->query($current_sql);

    if ($current_result->num_rows > 0) {
        $current_data = $current_result->fetch_assoc();

        // Insert into position history
        $history_sql = "INSERT INTO position_history 
                        (employee_id, previous_department, new_department, previous_job_title, new_job_title, 
                         previous_salary, new_salary, change_type, change_date, effective_date, reason, approved_by) 
                        VALUES ('$employee_id', '{$current_data['department']}', '$new_department', 
                                '{$current_data['job_title']}', '$new_job_title', '{$current_data['salary']}', 
                                '$new_salary', '$change_type', '$change_date', '$effective_date', '$reason', '$approved_by')";

        if ($conn->query($history_sql) === TRUE) {
            // Update employee record
            $update_sql = "UPDATE employees SET department = '$new_department', job_title = '$new_job_title', salary = '$new_salary' WHERE id = '$employee_id'";

            if ($conn->query($update_sql) === TRUE) {
                // Update supervisor relationship if provided
                if (!empty($new_supervisor)) {
                    // End previous supervisor relationship
                    $end_previous_sql = "UPDATE supervisors SET end_date = '$effective_date', is_current = FALSE 
                                         WHERE employee_id = '$employee_id' AND is_current = TRUE";
                    $conn->query($end_previous_sql);

                    // Add new supervisor relationship
                    $supervisor_sql = "INSERT INTO supervisors (employee_id, supervisor_id, department, start_date) 
                                       VALUES ('$employee_id', '$new_supervisor', '$new_department', '$effective_date')";
                    $conn->query($supervisor_sql);
                }

                $message = "Position change recorded successfully!";
                $message_type = "success";
            } else {
                $message = "Error updating employee record: " . $conn->error;
                $message_type = "error";
            }
        } else {
            $message = "Error recording position history: " . $conn->error;
            $message_type = "error";
        }
    }
}

// Assign Supervisor
if (isset($_POST['assign_supervisor'])) {
    $employee_id = $conn->real_escape_string($_POST['employee_id']);
    $supervisor_id = $conn->real_escape_string($_POST['supervisor_id']);
    $start_date = $conn->real_escape_string($_POST['start_date']);

    // End previous supervisor relationship
    $end_previous_sql = "UPDATE supervisors SET end_date = '$start_date', is_current = FALSE 
                         WHERE employee_id = '$employee_id' AND is_current = TRUE";
    $conn->query($end_previous_sql);

    // Get employee department
    $dept_sql = "SELECT department FROM employees WHERE id = '$employee_id'";
    $dept_result = $conn->query($dept_sql);
    $department = $dept_result->fetch_assoc()['department'];

    // Add new supervisor relationship
    $supervisor_sql = "INSERT INTO supervisors (employee_id, supervisor_id, department, start_date) 
                       VALUES ('$employee_id', '$supervisor_id', '$department', '$start_date')";

    if ($conn->query($supervisor_sql) === TRUE) {
        $message = "Supervisor assigned successfully!";
        $message_type = "success";
    } else {
        $message = "Error assigning supervisor: " . $conn->error;
        $message_type = "error";
    }
}

// Fetch employees for dropdowns - include all necessary fields for Employee Overview tab
$employees_sql = "SELECT id, name, department, job_title, salary, employment_status, hire_date FROM employees WHERE status = 'Active' ORDER BY name";
$employees_result = $conn->query($employees_sql);
$employees = [];
while ($row = $employees_result->fetch_assoc()) {
    $employees[] = $row;
}

// Fetch departments
$departments_sql = "SELECT DISTINCT department FROM employees ORDER BY department";
$departments_result = $conn->query($departments_sql);
$departments = [];
while ($row = $departments_result->fetch_assoc()) {
    $departments[] = $row['department'];
}

// Fetch job titles
$titles_sql = "SELECT DISTINCT job_title FROM employees ORDER BY job_title";
$titles_result = $conn->query($titles_sql);
$job_titles = [];
while ($row = $titles_result->fetch_assoc()) {
    $job_titles[] = $row['job_title'];
}

// Fetch position history with employee details
$history_sql = "SELECT ph.*, e.name as employee_name, e.department as current_department, 
                e.job_title as current_job_title, e.salary as current_salary,
                s.name as supervisor_name
                FROM position_history ph
                JOIN employees e ON ph.employee_id = e.id
                LEFT JOIN employees s ON ph.new_supervisor = s.id
                ORDER BY ph.change_date DESC, ph.effective_date DESC";
$history_result = $conn->query($history_sql);

// Fetch current supervisor relationships
$supervisors_sql = "SELECT s.*, e.name as employee_name, e.department, e.job_title,
                   sup.name as supervisor_name, sup.job_title as supervisor_title
                   FROM supervisors s
                   JOIN employees e ON s.employee_id = e.id
                   JOIN employees sup ON s.supervisor_id = sup.id
                   WHERE s.is_current = TRUE
                   ORDER BY e.department, e.name";
$supervisors_result = $conn->query($supervisors_sql);

// Get statistics
$stats_sql = "SELECT 
                COUNT(*) as total_changes,
                COUNT(CASE WHEN change_type = 'Promotion' THEN 1 END) as promotions,
                COUNT(CASE WHEN change_type = 'Transfer' THEN 1 END) as transfers,
                COUNT(CASE WHEN change_type = 'Demotion' THEN 1 END) as demotions,
                COUNT(CASE WHEN change_type = 'Lateral Move' THEN 1 END) as lateral_moves,
                (SELECT COUNT(*) FROM supervisors WHERE is_current = TRUE) as supervisor_relationships
              FROM position_history";
$stats_result = $conn->query($stats_sql);
$stats = $stats_result->fetch_assoc();

// Close connection
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Job & Position Tracking | HR System</title>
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

        /* Tab Styles */
        .tabs-container {
            padding: 0 1.5rem;
        }

        .tabs {
            display: flex;
            border-bottom: 1px solid #e3e6f0;
            margin-bottom: 1.5rem;
        }

        body.dark-mode .tabs {
            border-bottom: 1px solid #4a5568;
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
            border-bottom: 3px solid var(--primary-color);
        }

        body.dark-mode .tab.active {
            color: #63b3ed;
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        /* Message Styles */
        .message {
            padding: 1rem;
            margin: 1rem 1.5rem;
            border-radius: var(--border-radius);
            font-weight: 600;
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
            padding: 2rem;
            width: 90%;
            max-width: 700px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: var(--shadow);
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
        }

        body.dark-mode .close-btn {
            color: #a0aec0;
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
        }

        body.dark-mode .form-input,
        body.dark-mode .form-select,
        body.dark-mode .form-textarea {
            background: #2d3748;
            border-color: #4a5568;
            color: white;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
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
        }

        .btn-primary {
            background: var(--primary-color);
            color: white;
        }

        .btn-success {
            background: var(--success-color);
            color: white;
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

        /* Change type badges */
        .change-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .badge-promotion {
            background: #d4edda;
            color: #155724;
        }

        body.dark-mode .badge-promotion {
            background: #22543d;
            color: #9ae6b4;
        }

        .badge-transfer {
            background: #d1ecf1;
            color: #0c5460;
        }

        body.dark-mode .badge-transfer {
            background: #2c5282;
            color: #90cdf4;
        }

        .badge-demotion {
            background: #f8d7da;
            color: #721c24;
        }

        body.dark-mode .badge-demotion {
            background: #742a2a;
            color: #feb2b2;
        }

        .badge-lateral {
            background: #fff3cd;
            color: #856404;
        }

        body.dark-mode .badge-lateral {
            background: #744210;
            color: #f6e05e;
        }

        /* Comparison arrows */
        .change-arrow {
            font-weight: bold;
            margin: 0 0.5rem;
        }

        .arrow-up {
            color: var(--success-color);
        }

        .arrow-down {
            color: var(--danger-color);
        }

        .arrow-right {
            color: var(--info-color);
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
            padding: 8px 16px;
            border: none;
            border-radius: var(--border-radius);
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 5px;
            font-size: 0.9rem;
        }

        .action-btn.primary {
            background-color: var(--primary-color);
            color: white;
        }

        .action-btn.success {
            background-color: var(--success-color);
            color: white;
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
        }

        body.dark-mode .stat-card {
            background: #2d3748;
        }

        .stat-card.primary {
            border-left-color: var(--primary-color);
        }

        .stat-card.success {
            border-left-color: var(--success-color);
        }

        .stat-card.info {
            border-left-color: var(--info-color);
        }

        .stat-card.warning {
            border-left-color: var(--warning-color);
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

        .data-table tr:hover {
            background: #f8f9fc;
        }

        body.dark-mode .data-table tr:hover {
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

        /* Change details */
        .change-details {
            background: #f8f9fc;
            padding: 0.5rem;
            border-radius: var(--border-radius);
            margin: 0.25rem 0;
        }

        body.dark-mode .change-details {
            background: #2d3748;
        }

        /* Responsive */
        @media(max-width:768px) {
            .main-content {
                padding: 1rem;
            }

            .stats-container {
                grid-template-columns: 1fr;
            }

            .data-table {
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

            .tabs {
                flex-direction: column;
            }

            .form-row {
                grid-template-columns: 1fr;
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

    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="content-area">
            <!-- Messages -->
            <?php if ($message): ?>
                <div class="message <?php echo $message_type; ?>">
                    <?php echo $message; ?>
                </div>
            <?php endif; ?>

            <!-- Page Header -->
            <div class="page-header">
                <div>
                    <h1 class="page-title">Job & Position Tracking</h1>
                    <p class="page-subtitle">Track promotions, transfers, and supervisor relationships</p>
                </div>
                <div class="action-buttons">
                    <button class="action-btn primary" onclick="openPositionChangeModal()">
                        <i class="fas fa-briefcase"></i> Record Position Change
                    </button>
                    <button class="action-btn success" onclick="openSupervisorModal()">
                        <i class="fas fa-user-tie"></i> Assign Supervisor
                    </button>
                </div>
            </div>

            <!-- Statistics Cards -->
            <div class="stats-container">
                <div class="stat-card primary">
                    <div class="stat-value"><?php echo $stats['total_changes']; ?></div>
                    <div class="stat-label">Total Position Changes</div>
                </div>
                <div class="stat-card success">
                    <div class="stat-value"><?php echo $stats['promotions']; ?></div>
                    <div class="stat-label">Promotions</div>
                </div>
                <div class="stat-card info">
                    <div class="stat-value"><?php echo $stats['transfers']; ?></div>
                    <div class="stat-label">Department Transfers</div>
                </div>
                <div class="stat-card warning">
                    <div class="stat-value"><?php echo $stats['supervisor_relationships']; ?></div>
                    <div class="stat-label">Active Supervisor Relationships</div>
                </div>
            </div>

            <!-- Tabs -->
            <div class="tabs-container">
                <div class="tabs">
                    <button class="tab active" onclick="openTab('position-history')">Position History</button>
                    <button class="tab" onclick="openTab('supervisor-relationships')">Supervisor Relationships</button>
                    <button class="tab" onclick="openTab('employee-overview')">Employee Overview</button>
                </div>

                <!-- Position History Tab -->
                <div id="position-history" class="tab-content active">
                    <div class="table-container">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Employee</th>
                                    <th>Change Type</th>
                                    <th>Department Change</th>
                                    <th>Position Change</th>
                                    <th>Salary Change</th>
                                    <th>Effective Date</th>
                                    <th>Approved By</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($history_result->num_rows > 0): ?>
                                    <?php while ($history = $history_result->fetch_assoc()):
                                        $salary_change = $history['new_salary'] - $history['previous_salary'];
                                        $salary_arrow = $salary_change > 0 ? 'arrow-up' : ($salary_change < 0 ? 'arrow-down' : 'arrow-right');
                                    ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo htmlspecialchars($history['employee_name']); ?></strong>
                                                <br><small>Current: <?php echo htmlspecialchars($history['current_job_title']); ?></small>
                                            </td>
                                            <td>
                                                <?php
                                                $badge_class = '';
                                                switch ($history['change_type']) {
                                                    case 'Promotion':
                                                        $badge_class = 'badge-promotion';
                                                        break;
                                                    case 'Transfer':
                                                        $badge_class = 'badge-transfer';
                                                        break;
                                                    case 'Demotion':
                                                        $badge_class = 'badge-demotion';
                                                        break;
                                                    case 'Lateral Move':
                                                        $badge_class = 'badge-lateral';
                                                        break;
                                                }
                                                ?>
                                                <span class="change-badge <?php echo $badge_class; ?>">
                                                    <?php echo $history['change_type']; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="change-details">
                                                    <?php echo htmlspecialchars($history['previous_department']); ?>
                                                    <span class="change-arrow arrow-right">→</span>
                                                    <?php echo htmlspecialchars($history['new_department']); ?>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="change-details">
                                                    <?php echo htmlspecialchars($history['previous_job_title']); ?>
                                                    <span class="change-arrow arrow-right">→</span>
                                                    <?php echo htmlspecialchars($history['new_job_title']); ?>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="change-details">
                                                    <span class="currency">₱<?php echo number_format($history['previous_salary'], 2); ?></span>
                                                    <span class="change-arrow <?php echo $salary_arrow; ?>">
                                                        <?php echo $salary_change > 0 ? '↗' : ($salary_change < 0 ? '↘' : '→'); ?>
                                                    </span>
                                                    <span class="currency">₱<?php echo number_format($history['new_salary'], 2); ?></span>
                                                    <br>
                                                    <small><?php echo $salary_change >= 0 ? '+' : ''; ?>₱<?php echo number_format(abs($salary_change), 2); ?></small>
                                                </div>
                                            </td>
                                            <td><?php echo date('M j, Y', strtotime($history['effective_date'])); ?></td>
                                            <td><?php echo $history['approved_by'] ? htmlspecialchars($history['approved_by']) : 'N/A'; ?></td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="7" style="text-align: center;">No position history found.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Supervisor Relationships Tab -->
                <div id="supervisor-relationships" class="tab-content">
                    <div class="table-container">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Employee</th>
                                    <th>Department</th>
                                    <th>Position</th>
                                    <th>Supervisor</th>
                                    <th>Supervisor Position</th>
                                    <th>Reporting Since</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($supervisors_result->num_rows > 0): ?>
                                    <?php while ($supervisor = $supervisors_result->fetch_assoc()): ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($supervisor['employee_name']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($supervisor['department']); ?></td>
                                            <td><?php echo htmlspecialchars($supervisor['job_title']); ?></td>
                                            <td><strong><?php echo htmlspecialchars($supervisor['supervisor_name']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($supervisor['supervisor_title']); ?></td>
                                            <td><?php echo date('M j, Y', strtotime($supervisor['start_date'])); ?></td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" style="text-align: center;">No supervisor relationships found.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Employee Overview Tab -->
                <div id="employee-overview" class="tab-content">
                    <div class="table-container">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Employee</th>
                                    <th>Department</th>
                                    <th>Current Position</th>
                                    <th>Salary</th>
                                    <th>Employment Status</th>
                                    <th>Tenure</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($employees) > 0): ?>
                                    <?php foreach ($employees as $employee):
                                        $hire_date = new DateTime($employee['hire_date']);
                                        $today = new DateTime();
                                        $tenure = $hire_date->diff($today);
                                        $tenure_text = $tenure->y > 0 ? $tenure->y . ' years' : ($tenure->m > 0 ? $tenure->m . ' months' : $tenure->d . ' days');
                                    ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($employee['name']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($employee['department']); ?></td>
                                            <td><?php echo htmlspecialchars($employee['job_title']); ?></td>
                                            <td class="currency">₱<?php echo number_format($employee['salary'], 2); ?></td>
                                            <td>
                                                <span class="change-badge badge-promotion">
                                                    <?php echo htmlspecialchars($employee['employment_status']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo $tenure_text; ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" style="text-align: center;">No employees found.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Position Change Modal -->
    <div id="positionChangeModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Record Position Change</h3>
                <button class="close-btn" onclick="closePositionChangeModal()">&times;</button>
            </div>
            <form method="POST" action="">
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Employee</label>
                        <select class="form-select" name="employee_id" id="employee_select" required onchange="loadEmployeeDetails()">
                            <option value="">Select Employee</option>
                            <?php foreach ($employees as $employee): ?>
                                <option value="<?php echo $employee['id']; ?>">
                                    <?php echo htmlspecialchars($employee['name']); ?> - <?php echo htmlspecialchars($employee['department']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Change Type</label>
                        <select class="form-select" name="change_type" required>
                            <option value="Promotion">Promotion</option>
                            <option value="Transfer">Department Transfer</option>
                            <option value="Lateral Move">Lateral Move</option>
                            <option value="Demotion">Demotion</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Current Department</label>
                        <input type="text" class="form-input" id="current_department" readonly>
                    </div>
                    <div class="form-group">
                        <label class="form-label">New Department</label>
                        <select class="form-select" name="new_department" required>
                            <option value="">Select Department</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?php echo htmlspecialchars($dept); ?>"><?php echo htmlspecialchars($dept); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Current Position</label>
                        <input type="text" class="form-input" id="current_job_title" readonly>
                    </div>
                    <div class="form-group">
                        <label class="form-label">New Position</label>
                        <select class="form-select" name="new_job_title" required>
                            <option value="">Select Job Title</option>
                            <?php foreach ($job_titles as $title): ?>
                                <option value="<?php echo htmlspecialchars($title); ?>"><?php echo htmlspecialchars($title); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Current Salary</label>
                        <input type="text" class="form-input" id="current_salary" readonly>
                    </div>
                    <div class="form-group">
                        <label class="form-label">New Salary (₱)</label>
                        <input type="number" class="form-input" name="new_salary" step="0.01" min="0" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Change Date</label>
                        <input type="date" class="form-input" name="change_date" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Effective Date</label>
                        <input type="date" class="form-input" name="effective_date" required>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">New Supervisor (Optional)</label>
                    <select class="form-select" name="new_supervisor">
                        <option value="">Select Supervisor</option>
                        <?php foreach ($employees as $employee): ?>
                            <option value="<?php echo $employee['id']; ?>">
                                <?php echo htmlspecialchars($employee['name']); ?> - <?php echo htmlspecialchars($employee['job_title']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Reason for Change</label>
                    <textarea class="form-textarea" name="reason" rows="3" placeholder="Explain the reason for this position change..."></textarea>
                </div>

                <div class="form-group">
                    <label class="form-label">Approved By</label>
                    <input type="text" class="form-input" name="approved_by" placeholder="Name of approving manager">
                </div>

                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="closePositionChangeModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary" name="add_position_change">Record Change</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Assign Supervisor Modal -->
    <div id="supervisorModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Assign Supervisor</h3>
                <button class="close-btn" onclick="closeSupervisorModal()">&times;</button>
            </div>
            <form method="POST" action="">
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Employee</label>
                        <select class="form-select" name="employee_id" required>
                            <option value="">Select Employee</option>
                            <?php foreach ($employees as $employee): ?>
                                <option value="<?php echo $employee['id']; ?>">
                                    <?php echo htmlspecialchars($employee['name']); ?> - <?php echo htmlspecialchars($employee['department']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Supervisor</label>
                        <select class="form-select" name="supervisor_id" required>
                            <option value="">Select Supervisor</option>
                            <?php foreach ($employees as $employee): ?>
                                <option value="<?php echo $employee['id']; ?>">
                                    <?php echo htmlspecialchars($employee['name']); ?> - <?php echo htmlspecialchars($employee['job_title']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Effective Date</label>
                    <input type="date" class="form-input" name="start_date" required>
                </div>

                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeSupervisorModal()">Cancel</button>
                    <button type="submit" class="btn btn-success" name="assign_supervisor">Assign Supervisor</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Tab functionality
        function openTab(tabName) {
            // Hide all tab content
            const tabContents = document.querySelectorAll('.tab-content');
            tabContents.forEach(tab => tab.classList.remove('active'));

            // Remove active class from all tabs
            const tabs = document.querySelectorAll('.tab');
            tabs.forEach(tab => tab.classList.remove('active'));

            // Show the selected tab content and activate the tab
            document.getElementById(tabName).classList.add('active');
            event.currentTarget.classList.add('active');
        }

        // Modal functions
        function openPositionChangeModal() {
            document.getElementById('positionChangeModal').style.display = 'flex';
            // Set default dates
            const today = new Date().toISOString().split('T')[0];
            document.querySelector('input[name="change_date"]').value = today;
            document.querySelector('input[name="effective_date"]').value = today;
        }

        function closePositionChangeModal() {
            document.getElementById('positionChangeModal').style.display = 'none';
        }

        function openSupervisorModal() {
            document.getElementById('supervisorModal').style.display = 'flex';
            // Set default date
            const today = new Date().toISOString().split('T')[0];
            document.querySelector('input[name="start_date"]').value = today;
        }

        function closeSupervisorModal() {
            document.getElementById('supervisorModal').style.display = 'none';
        }

        // Load employee details when selected
        function loadEmployeeDetails() {
            const employeeId = document.getElementById('employee_select').value;
            const employees = <?php echo json_encode($employees); ?>;

            const employee = employees.find(emp => emp.id == employeeId);
            if (employee) {
                document.getElementById('current_department').value = employee.department;
                document.getElementById('current_job_title').value = employee.job_title;
                document.getElementById('current_salary').value = '₱' + parseFloat(employee.salary).toLocaleString('en-PH', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                });
            } else {
                document.getElementById('current_department').value = '';
                document.getElementById('current_job_title').value = '';
                document.getElementById('current_salary').value = '';
            }
        }

        // Close modals when clicking outside
        window.onclick = function(event) {
            const modals = document.querySelectorAll('.modal');
            modals.forEach(modal => {
                if (event.target === modal) {
                    modal.style.display = 'none';
                }
            });
        }

        // Auto-hide messages after 5 seconds
        setTimeout(() => {
            const messages = document.querySelectorAll('.message');
            messages.forEach(message => {
                message.style.display = 'none';
            });
        }, 5000);

        // Initialize date fields
        document.addEventListener('DOMContentLoaded', function() {
            const today = new Date().toISOString().split('T')[0];
            const dateInputs = document.querySelectorAll('input[type="date"]');
            dateInputs.forEach(input => {
                if (!input.value) {
                    input.value = today;
                }
            });
        });
    </script>
</body>

</html>