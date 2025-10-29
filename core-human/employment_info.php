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
    echo '<script>window.location.href = "' . $current_url . '";</script>';
    exit;
}

$currentTheme = $_SESSION['theme'];

include '../config/db.php';

// Fetch departments and job titles from database
$departments_sql = "SELECT DISTINCT department FROM employees ORDER BY department";
$departments_result = $conn->query($departments_sql);
$departments = [];
while ($row = $departments_result->fetch_assoc()) {
    $departments[] = $row['department'];
}

$job_titles_sql = "SELECT DISTINCT job_title FROM employees ORDER BY job_title";
$job_titles_result = $conn->query($job_titles_sql);
$job_titles = [];
while ($row = $job_titles_result->fetch_assoc()) {
    $job_titles[] = $row['job_title'];
}

// Handle form submissions
$message = '';
$message_type = '';

// Check for session messages first
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    $message_type = $_SESSION['message_type'];
    unset($_SESSION['message']);
    unset($_SESSION['message_type']);
}

// Add Employee - DEFAULT EMPLOYMENT STATUS SET TO "CONTRACT"
if (isset($_POST['add_employee'])) {
    $name = $conn->real_escape_string($_POST['name']);
    $department = $conn->real_escape_string($_POST['department']);
    $job_title = $conn->real_escape_string($_POST['job_title']);
    $employment_status = $conn->real_escape_string($_POST['employment_status']);
    $hire_date = $conn->real_escape_string($_POST['hire_date']);
    $status = $conn->real_escape_string($_POST['status']);

    $sql = "INSERT INTO employees (name, department, job_title, employment_status, hire_date, status) 
            VALUES ('$name', '$department', '$job_title', '$employment_status', '$hire_date', '$status')";

    if ($conn->query($sql) === TRUE) {
        $_SESSION['message'] = "Employee added successfully!";
        $_SESSION['message_type'] = "success";
        echo '<script>window.location.href = "employment_info.php";</script>';
        exit;
    } else {
        $message = "Error adding employee: " . $conn->error;
        $message_type = "error";
    }
}

// Update Employee - First fetch employee data
$employee_to_edit = null;
if (isset($_GET['edit_id'])) {
    $edit_id = $conn->real_escape_string($_GET['edit_id']);
    $sql = "SELECT * FROM employees WHERE id = '$edit_id'";
    $result = $conn->query($sql);
    if ($result->num_rows > 0) {
        $employee_to_edit = $result->fetch_assoc();
    }
}

// Update Employee - Process form submission
if (isset($_POST['update_employee'])) {
    $id = $conn->real_escape_string($_POST['employee_id']);
    $name = $conn->real_escape_string($_POST['name']);
    $department = $conn->real_escape_string($_POST['department']);
    $job_title = $conn->real_escape_string($_POST['job_title']);
    // EMPLOYMENT STATUS IS NOT UPDATED - RETAIN ORIGINAL VALUE
    $hire_date = $conn->real_escape_string($_POST['hire_date']);
    $status = $conn->real_escape_string($_POST['status']);

    // UPDATE WITHOUT CHANGING EMPLOYMENT STATUS
    $sql = "UPDATE employees SET 
            name='$name', 
            department='$department', 
            job_title='$job_title', 
            hire_date='$hire_date', 
            status='$status' 
            WHERE id='$id'";

    if ($conn->query($sql) === TRUE) {
        $_SESSION['message'] = "Employee updated successfully!";
        $_SESSION['message_type'] = "success";
        echo '<script>window.location.href = "employment_info.php";</script>';
        exit;
    } else {
        $message = "Error updating employee: " . $conn->error;
        $message_type = "error";
    }
}

// Delete Employee - First confirm deletion
$employee_to_delete = null;
if (isset($_GET['delete_id'])) {
    $delete_id = $conn->real_escape_string($_GET['delete_id']);
    $sql = "SELECT * FROM employees WHERE id = '$delete_id'";
    $result = $conn->query($sql);
    if ($result->num_rows > 0) {
        $employee_to_delete = $result->fetch_assoc();
    }
}

// Delete Employee - Process form submission
if (isset($_POST['delete_employee'])) {
    $id = $conn->real_escape_string($_POST['employee_id']);

    $sql = "DELETE FROM employees WHERE id='$id'";

    if ($conn->query($sql) === TRUE) {
        $_SESSION['message'] = "Employee deleted successfully!";
        $_SESSION['message_type'] = "success";
        echo '<script>window.location.href = "employment_info.php";</script>';
        exit;
    } else {
        $message = "Error deleting employee: " . $conn->error;
        $message_type = "error";
    }
}

// View Employee
$employee_to_view = null;
if (isset($_GET['view_id'])) {
    $view_id = $conn->real_escape_string($_GET['view_id']);
    $sql = "SELECT * FROM employees WHERE id = '$view_id'";
    $result = $conn->query($sql);
    if ($result->num_rows > 0) {
        $employee_to_view = $result->fetch_assoc();
    }
}

// Handle filters
$employment_status_filter = isset($_GET['employment_status']) ? $_GET['employment_status'] : '';
$employee_status_filter = isset($_GET['employee_status']) ? $_GET['employee_status'] : '';
$department_filter = isset($_GET['department']) ? $_GET['department'] : '';

// Build WHERE clause for filters
$where_conditions = [];
if (!empty($employment_status_filter)) {
    $where_conditions[] = "employment_status = '" . $conn->real_escape_string($employment_status_filter) . "'";
}
if (!empty($employee_status_filter)) {
    $where_conditions[] = "status = '" . $conn->real_escape_string($employee_status_filter) . "'";
}
if (!empty($department_filter)) {
    $where_conditions[] = "department = '" . $conn->real_escape_string($department_filter) . "'";
}

$where_clause = '';
if (!empty($where_conditions)) {
    $where_clause = "WHERE " . implode(' AND ', $where_conditions);
}

// Fetch employee data for table with filters
$sql = "SELECT id, name, department, job_title, employment_status, hire_date, status 
        FROM employees 
        $where_clause
        ORDER BY department, name";
$result = $conn->query($sql);

// Get statistics - UPDATED: New employment status options
$stats_sql = "SELECT 
                COUNT(*) as total_employees,
                COUNT(CASE WHEN status = 'Active' THEN 1 END) as active_employees,
                COUNT(CASE WHEN employment_status = 'Regular' THEN 1 END) as regular,
                COUNT(CASE WHEN employment_status = 'Probationary' THEN 1 END) as probationary,
                COUNT(CASE WHEN employment_status = 'Contract' THEN 1 END) as contract,
                COUNT(CASE WHEN employment_status = 'Project-Based' THEN 1 END) as project_based,
                COUNT(CASE WHEN employment_status = 'Seasonal' THEN 1 END) as seasonal,
                COUNT(CASE WHEN employment_status = 'Intern' THEN 1 END) as intern,
                COUNT(CASE WHEN employment_status = 'Trainee' THEN 1 END) as trainee
              FROM employees";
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
    <title>Admin Dashboard | Employee Management</title>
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

        /* Filter Styles */
        .filter-container {
            padding: 1.5rem;
            background: white;
            border-bottom: 1px solid #e3e6f0;
        }

        body.dark-mode .filter-container {
            background: var(--dark-card);
            border-bottom: 1px solid #4a5568;
        }

        .filter-form {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            align-items: end;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
        }

        .filter-label {
            font-weight: 600;
            margin-bottom: 0.5rem;
            color: #6c757d;
            font-size: 0.9rem;
        }

        body.dark-mode .filter-label {
            color: #a0aec0;
        }

        .filter-select {
            padding: 0.75rem;
            border: 1px solid #e3e6f0;
            border-radius: var(--border-radius);
            font-size: 1rem;
            background: white;
            transition: border-color 0.3s, box-shadow 0.3s;
        }

        .filter-select:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(78, 115, 223, 0.1);
        }

        body.dark-mode .filter-select {
            background: #2d3748;
            border-color: #4a5568;
            color: white;
        }

        body.dark-mode .filter-select:focus {
            border-color: #63b3ed;
            box-shadow: 0 0 0 3px rgba(99, 179, 237, 0.1);
        }

        .filter-actions {
            display: flex;
            gap: 0.5rem;
            align-items: end;
        }

        .filter-btn {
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

        .filter-btn.apply {
            background: var(--primary-color);
            color: white;
        }

        .filter-btn.apply:hover {
            background: #2e59d9;
            transform: translateY(-2px);
        }

        .filter-btn.reset {
            background: #6c757d;
            color: white;
        }

        .filter-btn.reset:hover {
            background: #5a6268;
            transform: translateY(-2px);
        }

        .active-filters {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin-top: 1rem;
            padding: 0.75rem;
            background: #f8f9fa;
            border-radius: var(--border-radius);
        }

        body.dark-mode .active-filters {
            background: #2d3748;
        }

        .filter-tag {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.4rem 0.8rem;
            background: var(--primary-color);
            color: white;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }

        .filter-tag .remove {
            background: none;
            border: none;
            color: white;
            cursor: pointer;
            padding: 0;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .filter-tag .remove:hover {
            background: rgba(255, 255, 255, 0.2);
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
            max-width: 500px;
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
        .form-select {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #e3e6f0;
            border-radius: var(--border-radius);
            font-size: 1rem;
            transition: border-color 0.3s, box-shadow 0.3s;
        }

        .form-input:focus,
        .form-select:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(78, 115, 223, 0.1);
        }

        body.dark-mode .form-input,
        body.dark-mode .form-select {
            background: #2d3748;
            border-color: #4a5568;
            color: white;
        }

        body.dark-mode .form-input:focus,
        body.dark-mode .form-select:focus {
            border-color: #63b3ed;
            box-shadow: 0 0 0 3px rgba(99, 179, 237, 0.1);
        }

        /* Disabled Field Styles */
        .disabled-field {
            background-color: #f8f9fa;
            color: #6c757d;
            cursor: not-allowed;
            opacity: 0.8;
            border: 1px solid #e3e6f0;
        }

        body.dark-mode .disabled-field {
            background-color: #4a5568;
            color: #a0aec0;
            border-color: #4a5568;
        }

        .info-text {
            color: #6c757d;
            font-size: 0.8rem;
            margin-top: 0.25rem;
            display: block;
            font-style: italic;
        }

        body.dark-mode .info-text {
            color: #a0aec0;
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

        .btn-danger {
            background: #dc3545;
            color: white;
        }

        .btn-danger:hover {
            background: #c82333;
        }

        .btn-secondary {
            background: #6c757d;
            color: white;
        }

        .btn-secondary:hover {
            background: #5a6268;
        }

        .btn-warning {
            background: #ffc107;
            color: #212529;
        }

        .btn-warning:hover {
            background: #e0a800;
        }

        /* Action buttons in table */
        .action-cell {
            display: flex;
            gap: 0.5rem;
        }

        .table-btn {
            padding: 0.4rem 0.8rem;
            border: none;
            border-radius: var(--border-radius);
            cursor: pointer;
            font-size: 0.8rem;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            font-weight: 500;
        }

        .table-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .table-btn.view {
            background: #17a2b8;
            color: white;
        }

        .table-btn.view:hover {
            background: #138496;
        }

        .table-btn.edit {
            background: #ffc107;
            color: #212529;
        }

        .table-btn.edit:hover {
            background: #e0a800;
        }

        .table-btn.delete {
            background: #dc3545;
            color: white;
        }

        .table-btn.delete:hover {
            background: #c82333;
        }

        /* View modal styles */
        .employee-details {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
        }

        .detail-group {
            margin-bottom: 1rem;
        }

        .detail-label {
            font-weight: 600;
            color: #6c757d;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        body.dark-mode .detail-label {
            color: #a0aec0;
        }

        .detail-value {
            font-size: 1rem;
            margin-top: 0.25rem;
            font-weight: 500;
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

        .action-btn.update {
            background-color: #ffc107;
            color: #212529;
        }

        .action-btn.update:hover {
            background-color: #e0a800;
        }

        .action-btn.view {
            background-color: #17a2b8;
            color: white;
        }

        .action-btn.view:hover {
            background-color: #138496;
        }

        .action-btn.delete {
            background-color: #dc3545;
            color: white;
        }

        .action-btn.delete:hover {
            background-color: #c82333;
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

        .stat-card.success {
            border-left-color: #1cc88a;
        }

        .stat-card.warning {
            border-left-color: #f6c23e;
        }

        .stat-card.danger {
            border-left-color: #e74a3b;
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

        .employees-table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            border-radius: var(--border-radius);
            overflow: hidden;
            box-shadow: var(--shadow);
        }

        body.dark-mode .employees-table {
            background: #2d3748;
        }

        .employees-table th {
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

        body.dark-mode .employees-table th {
            background: #2d3748;
            color: #63b3ed;
            border-bottom: 2px solid #4a5568;
        }

        .employees-table td {
            padding: 1rem;
            border-bottom: 1px solid #e3e6f0;
            transition: background-color 0.3s;
        }

        body.dark-mode .employees-table td {
            border-bottom: 1px solid #4a5568;
        }

        .employees-table tr:hover {
            background: #f8f9fc;
        }

        body.dark-mode .employees-table tr:hover {
            background: #2d3748;
        }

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

        .status-inactive {
            background: #f8d7da;
            color: #721c24;
        }

        body.dark-mode .status-inactive {
            background: #742a2a;
            color: #feb2b2;
        }

        .employment-badge {
            padding: 0.4rem 0.8rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .badge-regular {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        body.dark-mode .badge-regular {
            background: #22543d;
            color: #9ae6b4;
            border-color: #2d5a42;
        }

        .badge-probationary {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }

        body.dark-mode .badge-probationary {
            background: #5c4c0a;
            color: #fef3b2;
            border-color: #6b5a0b;
        }

        .badge-contract {
            background: #d1ecf1;
            color: #0c5460;
            border: 1px solid #b8dae2;
        }

        body.dark-mode .badge-contract {
            background: #1a4a52;
            color: #a8e6f1;
            border-color: #1f5a63;
        }

        .badge-project-based {
            background: #e2e3e5;
            color: #383d41;
            border: 1px solid #d6d8db;
        }

        body.dark-mode .badge-project-based {
            background: #4a5568;
            color: #e2e8f0;
            border-color: #718096;
        }

        .badge-seasonal {
            background: #d6d8f9;
            color: #464a6e;
            border: 1px solid #c1c4f1;
        }

        body.dark-mode .badge-seasonal {
            background: #2d3748;
            color: #b2b7ff;
            border-color: #4a5568;
        }

        .badge-intern {
            background: #cce7ff;
            color: #004085;
            border: 1px solid #b3d7ff;
        }

        body.dark-mode .badge-intern {
            background: #1a365d;
            color: #90cdf4;
            border-color: #2d3748;
        }

        .badge-trainee {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }

        body.dark-mode .badge-trainee {
            background: #5c4c0a;
            color: #fef3b2;
            border-color: #6b5a0b;
        }

        /* Responsive */
        @media(max-width:768px) {
            .main-content {
                padding: 1rem;
            }

            .stats-container {
                grid-template-columns: 1fr;
            }

            .employees-table {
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

            .employee-details {
                grid-template-columns: 1fr;
            }

            .action-cell {
                flex-direction: column;
            }

            .filter-form {
                grid-template-columns: 1fr;
            }

            .filter-actions {
                justify-content: stretch;
            }

            .filter-btn {
                flex: 1;
                justify-content: center;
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

            .filter-container {
                padding: 1rem;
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

            <!-- Page Header -->
            <div class="page-header">
                <div>
                    <h1 class="page-title">Employee Management System</h1>
                    <p class="page-subtitle">Manage employee information, departments, and employment status</p>
                </div>
            </div>

            <!-- Filter Section -->
            <div class="filter-container">
                <form method="GET" action="" class="filter-form">
                    <div class="filter-group">
                        <label class="filter-label">Contract Status</label>
                        <select class="filter-select" name="employment_status">
                            <option value="">All Employment Types</option>
                            <option value="Regular" <?php echo $employment_status_filter === 'Regular' ? 'selected' : ''; ?>>Regular</option>
                            <option value="Probationary" <?php echo $employment_status_filter === 'Probationary' ? 'selected' : ''; ?>>Probationary</option>
                            <option value="Contract" <?php echo $employment_status_filter === 'Contract' ? 'selected' : ''; ?>>Contract</option>
                            <option value="Project-Based" <?php echo $employment_status_filter === 'Project-Based' ? 'selected' : ''; ?>>Project-Based</option>
                            <option value="Seasonal" <?php echo $employment_status_filter === 'Seasonal' ? 'selected' : ''; ?>>Seasonal</option>
                            <option value="Intern" <?php echo $employment_status_filter === 'Intern' ? 'selected' : ''; ?>>Intern</option>
                            <option value="Trainee" <?php echo $employment_status_filter === 'Trainee' ? 'selected' : ''; ?>>Trainee</option>
                        </select>
                    </div>

                    <div class="filter-group">
                        <label class="filter-label">Employee Status</label>
                        <select class="filter-select" name="employee_status">
                            <option value="">All Statuses</option>
                            <option value="Active" <?php echo $employee_status_filter === 'Active' ? 'selected' : ''; ?>>Active</option>
                            <option value="Inactive" <?php echo $employee_status_filter === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>

                    <div class="filter-group">
                        <label class="filter-label">Department</label>
                        <select class="filter-select" name="department">
                            <option value="">All Departments</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?php echo htmlspecialchars($dept); ?>" <?php echo $department_filter === $dept ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($dept); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="filter-actions">
                        <button type="submit" class="filter-btn apply">
                            <i class="fas fa-filter"></i> Apply Filters
                        </button>
                        <a href="employment_info.php" class="filter-btn reset">
                            <i class="fas fa-times"></i> Reset
                        </a>
                    </div>
                </form>

                <!-- Active Filters Display -->
                <?php if (!empty($employment_status_filter) || !empty($employee_status_filter) || !empty($department_filter)): ?>
                    <div class="active-filters">
                        <span style="font-weight: 600; margin-right: 0.5rem;">Active Filters:</span>
                        <?php if (!empty($employment_status_filter)): ?>
                            <span class="filter-tag">
                                Employment: <?php echo $employment_status_filter; ?>
                                <a href="?<?php echo http_build_query(array_merge($_GET, ['employment_status' => ''])); ?>" class="remove">
                                    <i class="fas fa-times"></i>
                                </a>
                            </span>
                        <?php endif; ?>
                        <?php if (!empty($employee_status_filter)): ?>
                            <span class="filter-tag">
                                Status: <?php echo $employee_status_filter; ?>
                                <a href="?<?php echo http_build_query(array_merge($_GET, ['employee_status' => ''])); ?>" class="remove">
                                    <i class="fas fa-times"></i>
                                </a>
                            </span>
                        <?php endif; ?>
                        <?php if (!empty($department_filter)): ?>
                            <span class="filter-tag">
                                Department: <?php echo $department_filter; ?>
                                <a href="?<?php echo http_build_query(array_merge($_GET, ['department' => ''])); ?>" class="remove">
                                    <i class="fas fa-times"></i>
                                </a>
                            </span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Statistics Cards - UPDATED: New employment status options -->
            <div class="stats-container">
                <div class="stat-card primary">
                    <div class="stat-value"><?php echo $stats['total_employees']; ?></div>
                    <div class="stat-label">Total Employees</div>
                </div>
                <div class="stat-card success">
                    <div class="stat-value"><?php echo $stats['active_employees']; ?></div>
                    <div class="stat-label">Active Employees</div>
                </div>
                <div class="stat-card warning">
                    <div class="stat-value"><?php echo $stats['regular']; ?></div>
                    <div class="stat-label">Regular Employees</div>
                </div>
                <div class="stat-card danger">
                    <div class="stat-value"><?php echo $stats['probationary'] + $stats['contract'] + $stats['project_based'] + $stats['seasonal'] + $stats['intern'] + $stats['trainee']; ?></div>
                    <div class="stat-label">Other Employment Types</div>
                </div>
            </div>

            <!-- Employees Table -->
            <div class="table-container">
                <table class="employees-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Department</th>
                            <th>Position</th>
                            <th>Contract status</th>
                            <th>Hire Date</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($result->num_rows > 0): ?>
                            <?php while ($row = $result->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo $row['id']; ?></td>
                                    <td>
                                        <div class="employee-name"><?php echo htmlspecialchars($row['name']); ?></div>
                                    </td>
                                    <td><?php echo htmlspecialchars($row['department']); ?></td>
                                    <td><?php echo htmlspecialchars($row['job_title']); ?></td>
                                    <td>
                                        <?php
                                        $badge_class = '';
                                        $badge_icon = '';
                                        switch ($row['employment_status']) {
                                            case 'Regular':
                                                $badge_class = 'badge-regular';
                                                $badge_icon = 'user-check';
                                                break;
                                            case 'Probationary':
                                                $badge_class = 'badge-probationary';
                                                $badge_icon = 'user-clock';
                                                break;
                                            case 'Contract':
                                                $badge_class = 'badge-contract';
                                                $badge_icon = 'file-contract';
                                                break;
                                            case 'Project-Based':
                                                $badge_class = 'badge-project-based';
                                                $badge_icon = 'project-diagram';
                                                break;
                                            case 'Seasonal':
                                                $badge_class = 'badge-seasonal';
                                                $badge_icon = 'calendar-alt';
                                                break;
                                            case 'Intern':
                                                $badge_class = 'badge-intern';
                                                $badge_icon = 'user-graduate';
                                                break;
                                            case 'Trainee':
                                                $badge_class = 'badge-trainee';
                                                $badge_icon = 'user-graduate';
                                                break;
                                        }
                                        ?>
                                        <span class="employment-badge <?php echo $badge_class; ?>">
                                            <i class="fas fa-<?php echo $badge_icon; ?>"></i>
                                            <?php echo $row['employment_status']; ?>
                                        </span>
                                    </td>
                                    <td><?php echo date('M j, Y', strtotime($row['hire_date'])); ?></td>
                                    <td>
                                        <span class="status-badge <?php echo $row['status'] === 'Active' ? 'status-active' : 'status-inactive'; ?>">
                                            <i class="fas fa-<?php echo $row['status'] === 'Active' ? 'check-circle' : 'times-circle'; ?>"></i>
                                            <?php echo $row['status']; ?>
                                        </span>
                                    </td>
                                    <td class="action-cell">
                                        <button class="table-btn view" onclick="viewEmployee(<?php echo $row['id']; ?>)">
                                            <i class="fas fa-eye"></i> View
                                        </button>
                                        <button class="table-btn edit" onclick="editEmployee(<?php echo $row['id']; ?>)">
                                            <i class="fas fa-edit"></i> Edit
                                        </button>
                                        <button class="table-btn delete" onclick="deleteEmployee(<?php echo $row['id']; ?>)">
                                            <i class="fas fa-trash"></i> Delete
                                        </button>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" style="text-align: center; padding: 2rem;">
                                    <i class="fas fa-users" style="font-size: 3rem; color: #6c757d; margin-bottom: 1rem;"></i>
                                    <p>
                                        <?php if (!empty($employment_status_filter) || !empty($employee_status_filter) || !empty($department_filter)): ?>
                                            No employees found matching the selected filters.
                                        <?php else: ?>
                                            No employees found. Add your first employee to get started.
                                        <?php endif; ?>
                                    </p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Add Employee Modal - DEFAULT EMPLOYMENT STATUS SET TO "CONTRACT" -->
    <div id="addModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Add New Employee</h3>
                <button class="close-btn" onclick="closeAddModal()">&times;</button>
            </div>
            <form method="POST" action="">
                <div class="form-group">
                    <label class="form-label">Full Name</label>
                    <input type="text" class="form-input" name="name" placeholder="Enter employee full name" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Department</label>
                    <select class="form-select" name="department" required>
                        <option value="">Select Department</option>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?php echo htmlspecialchars($dept); ?>"><?php echo htmlspecialchars($dept); ?></option>
                        <?php endforeach; ?>
                        <option value="Other">Other (Please specify)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Job Title</label>
                    <select class="form-select" name="job_title" required>
                        <option value="">Select Job Title</option>
                        <?php foreach ($job_titles as $title): ?>
                            <option value="<?php echo htmlspecialchars($title); ?>"><?php echo htmlspecialchars($title); ?></option>
                        <?php endforeach; ?>
                        <option value="Other">Other (Please specify)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Employment Status</label>
                    <select class="form-select" name="employment_status" required>
                        <option value="Contract" selected>Contract</option>
                        <option value="Regular">Regular</option>
                        <option value="Probationary">Probationary</option>
                        <option value="Project-Based">Project-Based</option>
                        <option value="Seasonal">Seasonal</option>
                        <option value="Intern">Intern</option>
                        <option value="Trainee">Trainee</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Hire Date</label>
                    <input type="date" class="form-input" name="hire_date" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Status</label>
                    <select class="form-select" name="status" required>
                        <option value="Active">Active</option>
                        <option value="Inactive">Inactive</option>
                    </select>
                </div>
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeAddModal()">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                    <button type="submit" class="btn btn-primary" name="add_employee">
                        <i class="fas fa-plus"></i> Add Employee
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Employee Modal - EMPLOYMENT STATUS FIELD DISABLED -->
    <?php if ($employee_to_edit): ?>
        <div id="editModal" class="modal" style="display: flex;">
            <div class="modal-content">
                <div class="modal-header">
                    <h3 class="modal-title">Edit Employee</h3>
                    <button class="close-btn" onclick="closeEditModal()">&times;</button>
                </div>
                <form method="POST" action="">
                    <input type="hidden" name="employee_id" value="<?php echo $employee_to_edit['id']; ?>">
                    <div class="form-group">
                        <label class="form-label">Full Name</label>
                        <input type="text" class="form-input" name="name" value="<?php echo htmlspecialchars($employee_to_edit['name']); ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Department</label>
                        <select class="form-select" name="department" required>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?php echo htmlspecialchars($dept); ?>" <?php echo $dept == $employee_to_edit['department'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($dept); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Job Title</label>
                        <select class="form-select" name="job_title" required>
                            <?php foreach ($job_titles as $title): ?>
                                <option value="<?php echo htmlspecialchars($title); ?>" <?php echo $title == $employee_to_edit['job_title'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($title); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Employment Status</label>
                        <input type="text" class="form-input disabled-field" value="<?php echo $employee_to_edit['employment_status']; ?>" readonly disabled>
                        <input type="hidden" name="employment_status" value="<?php echo $employee_to_edit['employment_status']; ?>">
                        <span class="info-text">
                            <i class="fas fa-info-circle"></i> Employment status cannot be changed
                        </span>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Hire Date</label>
                        <input type="date" class="form-input" name="hire_date" value="<?php echo $employee_to_edit['hire_date']; ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Status</label>
                        <select class="form-select" name="status" required>
                            <option value="Active" <?php echo $employee_to_edit['status'] == 'Active' ? 'selected' : ''; ?>>Active</option>
                            <option value="Inactive" <?php echo $employee_to_edit['status'] == 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>
                    <div class="form-actions">
                        <button type="button" class="btn btn-secondary" onclick="closeEditModal()">
                            <i class="fas fa-times"></i> Cancel
                        </button>
                        <button type="submit" class="btn btn-primary" name="update_employee">
                            <i class="fas fa-save"></i> Update Employee
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <!-- Delete Confirmation Modal -->
    <?php if ($employee_to_delete): ?>
        <div id="deleteModal" class="modal" style="display: flex;">
            <div class="modal-content">
                <div class="modal-header">
                    <h3 class="modal-title">Delete Employee</h3>
                    <button class="close-btn" onclick="closeDeleteModal()">&times;</button>
                </div>
                <form method="POST" action="">
                    <input type="hidden" name="employee_id" value="<?php echo $employee_to_delete['id']; ?>">
                    <div class="form-group">
                        <div style="text-align: center; margin-bottom: 1.5rem;">
                            <i class="fas fa-exclamation-triangle" style="font-size: 3rem; color: #dc3545;"></i>
                        </div>
                        <p style="color: #dc3545; font-weight: 600; margin-bottom: 1rem; text-align: center;">
                            Are you sure you want to delete this employee?
                        </p>
                        <div class="employee-details">
                            <div class="detail-group">
                                <div class="detail-label">ID</div>
                                <div class="detail-value"><?php echo $employee_to_delete['id']; ?></div>
                            </div>
                            <div class="detail-group">
                                <div class="detail-label">Name</div>
                                <div class="detail-value"><?php echo htmlspecialchars($employee_to_delete['name']); ?></div>
                            </div>
                            <div class="detail-group">
                                <div class="detail-label">Department</div>
                                <div class="detail-value"><?php echo htmlspecialchars($employee_to_delete['department']); ?></div>
                            </div>
                            <div class="detail-group">
                                <div class="detail-label">Position</div>
                                <div class="detail-value"><?php echo htmlspecialchars($employee_to_delete['job_title']); ?></div>
                            </div>
                            <div class="detail-group">
                                <div class="detail-label">Employment Status</div>
                                <div class="detail-value">
                                    <span class="employment-badge <?php
                                                                    switch ($employee_to_delete['employment_status']) {
                                                                        case 'Regular':
                                                                            echo 'badge-regular';
                                                                            break;
                                                                        case 'Probationary':
                                                                            echo 'badge-probationary';
                                                                            break;
                                                                        case 'Contract':
                                                                            echo 'badge-contract';
                                                                            break;
                                                                        case 'Project-Based':
                                                                            echo 'badge-project-based';
                                                                            break;
                                                                        case 'Seasonal':
                                                                            echo 'badge-seasonal';
                                                                            break;
                                                                        case 'Intern':
                                                                            echo 'badge-intern';
                                                                            break;
                                                                        case 'Trainee':
                                                                            echo 'badge-trainee';
                                                                            break;
                                                                    }
                                                                    ?>">
                                        <?php echo $employee_to_delete['employment_status']; ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="button" class="btn btn-secondary" onclick="closeDeleteModal()">
                            <i class="fas fa-times"></i> Cancel
                        </button>
                        <button type="submit" class="btn btn-danger" name="delete_employee">
                            <i class="fas fa-trash"></i> Delete Employee
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <!-- View Employee Modal -->
    <?php if ($employee_to_view): ?>
        <div id="viewModal" class="modal" style="display: flex;">
            <div class="modal-content">
                <div class="modal-header">
                    <h3 class="modal-title">Employee Details</h3>
                    <button class="close-btn" onclick="closeViewModal()">&times;</button>
                </div>
                <div class="employee-details">
                    <div class="detail-group">
                        <div class="detail-label">Employee ID</div>
                        <div class="detail-value">#<?php echo $employee_to_view['id']; ?></div>
                    </div>
                    <div class="detail-group">
                        <div class="detail-label">Full Name</div>
                        <div class="detail-value"><?php echo htmlspecialchars($employee_to_view['name']); ?></div>
                    </div>
                    <div class="detail-group">
                        <div class="detail-label">Department</div>
                        <div class="detail-value"><?php echo htmlspecialchars($employee_to_view['department']); ?></div>
                    </div>
                    <div class="detail-group">
                        <div class="detail-label">Job Title</div>
                        <div class="detail-value"><?php echo htmlspecialchars($employee_to_view['job_title']); ?></div>
                    </div>
                    <div class="detail-group">
                        <div class="detail-label">Employment Status</div>
                        <div class="detail-value">
                            <span class="employment-badge <?php
                                                            switch ($employee_to_view['employment_status']) {
                                                                case 'Regular':
                                                                    echo 'badge-regular';
                                                                    break;
                                                                case 'Probationary':
                                                                    echo 'badge-probationary';
                                                                    break;
                                                                case 'Contract':
                                                                    echo 'badge-contract';
                                                                    break;
                                                                case 'Project-Based':
                                                                    echo 'badge-project-based';
                                                                    break;
                                                                case 'Seasonal':
                                                                    echo 'badge-seasonal';
                                                                    break;
                                                                case 'Intern':
                                                                    echo 'badge-intern';
                                                                    break;
                                                                case 'Trainee':
                                                                    echo 'badge-trainee';
                                                                    break;
                                                            }
                                                            ?>">
                                <i class="fas fa-<?php
                                                    echo $employee_to_view['employment_status'] === 'Regular' ? 'user-check' : ($employee_to_view['employment_status'] === 'Probationary' ? 'user-clock' : ($employee_to_view['employment_status'] === 'Contract' ? 'file-contract' : ($employee_to_view['employment_status'] === 'Project-Based' ? 'project-diagram' : ($employee_to_view['employment_status'] === 'Seasonal' ? 'calendar-alt' : 'user-graduate'))));
                                                    ?>"></i>
                                <?php echo $employee_to_view['employment_status']; ?>
                            </span>
                        </div>
                    </div>
                    <div class="detail-group">
                        <div class="detail-label">Hire Date</div>
                        <div class="detail-value"><?php echo date('F j, Y', strtotime($employee_to_view['hire_date'])); ?></div>
                    </div>
                    <div class="detail-group">
                        <div class="detail-label">Status</div>
                        <div class="detail-value">
                            <span class="status-badge <?php echo $employee_to_view['status'] === 'Active' ? 'status-active' : 'status-inactive'; ?>">
                                <i class="fas fa-<?php echo $employee_to_view['status'] === 'Active' ? 'check-circle' : 'times-circle'; ?>"></i>
                                <?php echo $employee_to_view['status']; ?>
                            </span>
                        </div>
                    </div>
                </div>
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeViewModal()">
                        <i class="fas fa-times"></i> Close
                    </button>
                    <button type="button" class="btn btn-warning" onclick="editEmployee(<?php echo $employee_to_view['id']; ?>)">
                        <i class="fas fa-edit"></i> Edit Employee
                    </button>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <script>
        // Modal functions
        function openAddModal() {
            document.getElementById('addModal').style.display = 'flex';
            document.body.style.overflow = 'hidden';
        }

        function closeAddModal() {
            document.getElementById('addModal').style.display = 'none';
            document.body.style.overflow = 'auto';
        }

        function closeEditModal() {
            window.location.href = window.location.pathname;
        }

        function closeDeleteModal() {
            window.location.href = window.location.pathname;
        }

        function closeViewModal() {
            window.location.href = window.location.pathname;
        }

        // Employee action functions
        function viewEmployee(employeeId) {
            window.location.href = '?view_id=' + employeeId;
        }

        function editEmployee(employeeId) {
            window.location.href = '?edit_id=' + employeeId;
        }

        function deleteEmployee(employeeId) {
            if (confirm('Are you sure you want to delete this employee?')) {
                window.location.href = '?delete_id=' + employeeId;
            }
        }

        // Close modals when clicking outside
        window.onclick = function(event) {
            const modals = document.querySelectorAll('.modal');
            modals.forEach(modal => {
                if (event.target === modal) {
                    if (modal.id === 'editModal' || modal.id === 'deleteModal' || modal.id === 'viewModal') {
                        window.location.href = window.location.pathname;
                    } else {
                        modal.style.display = 'none';
                        document.body.style.overflow = 'auto';
                    }
                }
            });
        }

        // Close modals with Escape key
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                const modals = document.querySelectorAll('.modal');
                modals.forEach(modal => {
                    if (modal.style.display === 'flex') {
                        if (modal.id === 'editModal' || modal.id === 'deleteModal' || modal.id === 'viewModal') {
                            window.location.href = window.location.pathname;
                        } else {
                            modal.style.display = 'none';
                            document.body.style.overflow = 'auto';
                        }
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

        // Enhance department and job title selects for "Other" option
        document.addEventListener('DOMContentLoaded', function() {
            const departmentSelect = document.querySelector('select[name="department"]');
            const jobTitleSelect = document.querySelector('select[name="job_title"]');

            function replaceWithInput(selectElement) {
                const input = document.createElement('input');
                input.type = 'text';
                input.name = selectElement.name;
                input.className = 'form-input';
                input.placeholder = 'Enter ' + (selectElement.name === 'department' ? 'department name' : 'job title');
                input.required = true;
                selectElement.parentNode.replaceChild(input, selectElement);
                input.focus();
            }

            if (departmentSelect) {
                departmentSelect.addEventListener('change', function() {
                    if (this.value === 'Other') {
                        replaceWithInput(this);
                    }
                });
            }

            if (jobTitleSelect) {
                jobTitleSelect.addEventListener('change', function() {
                    if (this.value === 'Other') {
                        replaceWithInput(this);
                    }
                });
            }

            // Add hover effects to table rows
            const tableRows = document.querySelectorAll('.employees-table tbody tr');
            tableRows.forEach(row => {
                row.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateX(5px)';
                });
                row.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateX(0)';
                });
            });
        });

        // Smooth scrolling for better UX
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function(e) {
                e.preventDefault();
                document.querySelector(this.getAttribute('href')).scrollIntoView({
                    behavior: 'smooth'
                });
            });
        });
    </script>
</body>

</html>