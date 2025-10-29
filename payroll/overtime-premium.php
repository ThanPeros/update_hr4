<?php
// overtime.php - Overtime & Premium Pay Calculator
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

// Fetch employees for dropdown
$employees = $conn->query("SELECT id, name, department FROM employees WHERE status = 'Active' ORDER BY name");

// Handle form submission
$calculation_result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['calculate_overtime'])) {
    $employee_id = $_POST['employee_id'];
    $basic_salary = $_POST['basic_salary'];
    $overtime_hours = $_POST['overtime_hours'];
    $premium_rate = $_POST['premium_rate'];

    // Get employee data if selected
    if ($employee_id && $employee_id != 'custom') {
        $employee_stmt = $conn->prepare("SELECT name, department FROM employees WHERE id = ?");
        $employee_stmt->bind_param("i", $employee_id);
        $employee_stmt->execute();
        $employee_result = $employee_stmt->get_result();
        $employee = $employee_result->fetch_assoc();
        $employee_stmt->close();
    }

    // Calculate overtime pay
    $calculation_result = calculateOvertimePay($basic_salary, $overtime_hours, $premium_rate);

    // Add employee info to result
    if (isset($employee) && $employee) {
        $calculation_result['employee_name'] = $employee['name'];
        $calculation_result['department'] = $employee['department'];
    } else {
        $calculation_result['employee_name'] = 'Custom Calculation';
        $calculation_result['department'] = 'N/A';
    }
}

// Basic Overtime Pay Calculation
function calculateOvertimePay($basic_salary, $overtime_hours, $premium_rate)
{
    $result = [];

    // Calculate hourly rate (assuming 26 working days per month, 8 hours per day)
    $hourly_rate = $basic_salary / (26 * 8);

    // Calculate overtime hourly rate
    $overtime_hourly_rate = $hourly_rate * ($premium_rate / 100);

    // Calculate total overtime pay
    $total_overtime_pay = $overtime_hourly_rate * $overtime_hours;

    $result = [
        'basic_salary' => $basic_salary,
        'hourly_rate' => $hourly_rate,
        'overtime_hours' => $overtime_hours,
        'premium_rate' => $premium_rate,
        'overtime_hourly_rate' => $overtime_hourly_rate,
        'total_overtime_pay' => $total_overtime_pay
    ];

    return $result;
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Overtime & Premium Pay Calculator | HR System</title>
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

        /* Navigation */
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

        /* Form Styles */
        .form-container {
            padding: 1.5rem;
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            margin: 1.5rem;
            transition: all 0.3s;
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
            border-bottom: 1px solid #4a5568;
        }

        .form-title {
            font-size: 1.2rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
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

        .form-actions {
            display: flex;
            gap: 1rem;
            margin-top: 2rem;
            padding-top: 1.5rem;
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

        .btn-secondary {
            background: #6c757d;
            color: white;
        }

        .btn-secondary:hover {
            background: #5a6268;
            transform: translateY(-1px);
        }

        /* Results Section */
        .results-container {
            padding: 1.5rem;
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            margin: 1.5rem;
            transition: all 0.3s;
        }

        body.dark-mode .results-container {
            background: var(--dark-card);
        }

        .results-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid #e3e6f0;
        }

        body.dark-mode .results-header {
            border-bottom: 1px solid #4a5568;
        }

        .results-title {
            font-size: 1.2rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .calculation-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
            margin-bottom: 1.5rem;
        }

        .calculation-card {
            background: #f8f9fc;
            padding: 1.5rem;
            border-radius: var(--border-radius);
            border-left: 4px solid var(--primary-color);
        }

        body.dark-mode .calculation-card {
            background: #2d3748;
        }

        .calculation-title {
            font-size: 1rem;
            font-weight: 600;
            margin-bottom: 1rem;
            color: var(--primary-color);
        }

        .calculation-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.75rem;
            padding-bottom: 0.75rem;
            border-bottom: 1px dashed #e3e6f0;
        }

        body.dark-mode .calculation-item {
            border-bottom: 1px dashed #4a5568;
        }

        .calculation-label {
            font-weight: 500;
            color: #6c757d;
        }

        body.dark-mode .calculation-label {
            color: #a0aec0;
        }

        .calculation-value {
            font-weight: 600;
        }

        .currency {
            font-family: 'Courier New', monospace;
        }

        .total-card {
            background: linear-gradient(135deg, var(--primary-color), #2e59d9);
            color: white;
            padding: 2rem;
            border-radius: var(--border-radius);
            text-align: center;
        }

        .total-label {
            font-size: 1rem;
            margin-bottom: 0.5rem;
            opacity: 0.9;
        }

        .total-value {
            font-size: 2rem;
            font-weight: 700;
        }

        /* Info Cards */
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
            margin: 1.5rem;
        }

        .info-card {
            background: white;
            padding: 1.5rem;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            border-left: 4px solid var(--info-color);
        }

        body.dark-mode .info-card {
            background: var(--dark-card);
        }

        .info-title {
            font-size: 1.1rem;
            font-weight: 600;
            margin-bottom: 1rem;
            color: var(--info-color);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .info-content {
            color: #6c757d;
            line-height: 1.6;
        }

        body.dark-mode .info-content {
            color: #a0aec0;
        }

        .formula-box {
            background: #f8f9fc;
            padding: 1rem;
            border-radius: var(--border-radius);
            margin-top: 1rem;
            font-family: 'Courier New', monospace;
            font-weight: 600;
        }

        body.dark-mode .formula-box {
            background: #2d3748;
        }

        /* Responsive */
        @media(max-width:768px) {
            .main-content {
                padding: 1rem;
            }

            .form-row {
                grid-template-columns: 1fr;
            }

            .calculation-grid {
                grid-template-columns: 1fr;
            }

            .info-grid {
                grid-template-columns: 1fr;
            }

            .form-actions {
                flex-direction: column;
            }
        }

        @media(max-width:480px) {
            .main-content {
                padding: 0.8rem;
            }

            .form-container,
            .results-container {
                margin: 1rem;
                padding: 1rem;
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
                    <i class="fas fa-clock"></i> Overtime & Premium Pay Calculator
                </h1>
                <p class="page-subtitle">Calculate overtime pay using basic formula</p>
            </div>

            <!-- Navigation -->
            <div class="nav-container">
                <div class="nav-breadcrumb">
                    <a href="../hr-dashboard/index.php" class="nav-link">
                        <i class="fas fa-home"></i> Dashboard
                    </a>
                    <span>/</span>
                    <a href="../payroll/emp-salary-records.php" class="nav-link">Salary Records</a>
                    <span>/</span>
                    <span>Overtime Calculator</span>
                </div>
            </div>

            <!-- Information Cards -->
            <div class="info-grid">
                <div class="info-card">
                    <h3 class="info-title">
                        <i class="fas fa-info-circle"></i> Basic Formula
                    </h3>
                    <div class="info-content">
                        <p><strong>Overtime Pay = Hours × Hourly Rate × Premium Rate</strong></p>
                        <div class="formula-box">
                            Hourly Rate = Basic Salary ÷ (26 days × 8 hours)<br>
                            Overtime Rate = Hourly Rate × Premium %<br>
                            Total OT Pay = Overtime Hours × Overtime Rate
                        </div>
                    </div>
                </div>

                <div class="info-card">
                    <h3 class="info-title">
                        <i class="fas fa-lightbulb"></i> Quick Tips
                    </h3>
                    <div class="info-content">
                        <p>• Standard work month: 26 days</p>
                        <p>• Standard work day: 8 hours</p>
                        <p>• Common premium rates: 125%, 130%, 169%</p>
                        <p>• Based on Philippine labor standards</p>
                    </div>
                </div>
            </div>

            <!-- Overtime Calculation Form -->
            <div class="form-container">
                <div class="form-header">
                    <h3 class="form-title">
                        <i class="fas fa-calculator"></i> Calculate Overtime Pay
                    </h3>
                </div>
                <form method="POST" id="overtimeForm">
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Select Employee (Optional)</label>
                            <select class="form-select" name="employee_id" id="employeeSelect">
                                <option value="custom">Custom Calculation</option>
                                <?php
                                if ($employees && $employees->num_rows > 0) {
                                    $employees->data_seek(0);
                                    while ($row = $employees->fetch_assoc()) {
                                        echo "<option value='{$row['id']}'>{$row['name']} - {$row['department']}</option>";
                                    }
                                }
                                ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Basic Monthly Salary (₱)</label>
                            <input type="number" class="form-input" name="basic_salary" id="basicSalary"
                                value="15000" min="0" step="0.01" required
                                placeholder="Enter basic monthly salary">
                        </div>

                        <div class="form-group">
                            <label class="form-label">Overtime Hours</label>
                            <input type="number" class="form-input" name="overtime_hours"
                                value="2" min="0" step="0.5" required
                                placeholder="Enter overtime hours">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Premium Rate (%)</label>
                            <select class="form-select" name="premium_rate" required>
                                <option value="125">125% (Regular Day)</option>
                                <option value="130">130% (Rest Day)</option>
                                <option value="169">169% (Special Holiday)</option>
                                <option value="200">200% (Regular Holiday)</option>
                                <option value="260">260% (Double Holiday)</option>
                                <option value="custom">Custom Rate</option>
                            </select>
                        </div>

                        <div class="form-group" id="customRateGroup" style="display: none;">
                            <label class="form-label">Custom Premium Rate (%)</label>
                            <input type="number" class="form-input" name="custom_premium_rate"
                                min="100" max="500" step="1"
                                placeholder="Enter custom premium rate">
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" name="calculate_overtime" class="btn btn-primary">
                            <i class="fas fa-calculator"></i> Calculate Overtime
                        </button>
                        <button type="reset" class="btn btn-secondary">
                            <i class="fas fa-redo"></i> Reset Form
                        </button>
                    </div>
                </form>
            </div>

            <!-- Calculation Results -->
            <?php if ($calculation_result): ?>
                <div class="results-container">
                    <div class="results-header">
                        <h3 class="results-title">
                            <i class="fas fa-chart-bar"></i> Overtime Calculation Results
                        </h3>
                    </div>

                    <div class="calculation-grid">
                        <div class="calculation-card">
                            <h4 class="calculation-title">Input Details</h4>
                            <div class="calculation-item">
                                <span class="calculation-label">Employee:</span>
                                <span class="calculation-value"><?php echo $calculation_result['employee_name']; ?></span>
                            </div>
                            <div class="calculation-item">
                                <span class="calculation-label">Department:</span>
                                <span class="calculation-value"><?php echo $calculation_result['department']; ?></span>
                            </div>
                            <div class="calculation-item">
                                <span class="calculation-label">Basic Salary:</span>
                                <span class="calculation-value currency">₱<?php echo number_format($calculation_result['basic_salary'], 2); ?></span>
                            </div>
                            <div class="calculation-item">
                                <span class="calculation-label">Overtime Hours:</span>
                                <span class="calculation-value"><?php echo $calculation_result['overtime_hours']; ?> hours</span>
                            </div>
                            <div class="calculation-item">
                                <span class="calculation-label">Premium Rate:</span>
                                <span class="calculation-value"><?php echo $calculation_result['premium_rate']; ?>%</span>
                            </div>
                        </div>

                        <div class="calculation-card">
                            <h4 class="calculation-title">Calculation Breakdown</h4>
                            <div class="calculation-item">
                                <span class="calculation-label">Hourly Rate:</span>
                                <span class="calculation-value currency">₱<?php echo number_format($calculation_result['hourly_rate'], 2); ?></span>
                            </div>
                            <div class="calculation-item">
                                <span class="calculation-label">Overtime Rate:</span>
                                <span class="calculation-value currency">₱<?php echo number_format($calculation_result['overtime_hourly_rate'], 2); ?></span>
                            </div>
                            <div class="calculation-item">
                                <span class="calculation-label">Overtime Hours:</span>
                                <span class="calculation-value"><?php echo $calculation_result['overtime_hours']; ?> hours</span>
                            </div>
                            <div class="calculation-item" style="border-bottom: 2px solid var(--primary-color);">
                                <span class="calculation-label">Calculation:</span>
                                <span class="calculation-value">
                                    <?php echo $calculation_result['overtime_hours']; ?> × ₱<?php echo number_format($calculation_result['overtime_hourly_rate'], 2); ?>
                                </span>
                            </div>
                        </div>

                        <div class="total-card">
                            <div class="total-label">Total Overtime Pay</div>
                            <div class="total-value currency">₱<?php echo number_format($calculation_result['total_overtime_pay'], 2); ?></div>
                            <div style="margin-top: 1rem; font-size: 0.9rem; opacity: 0.9;">
                                For <?php echo $calculation_result['overtime_hours']; ?> hours at <?php echo $calculation_result['premium_rate']; ?>% premium
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Show/hide custom rate input
            const premiumSelect = document.querySelector('select[name="premium_rate"]');
            const customRateGroup = document.getElementById('customRateGroup');

            premiumSelect.addEventListener('change', function() {
                if (this.value === 'custom') {
                    customRateGroup.style.display = 'block';
                } else {
                    customRateGroup.style.display = 'none';
                }
            });

            // Auto-fill basic salary when employee is selected
            const employeeSelect = document.getElementById('employeeSelect');
            const basicSalaryInput = document.getElementById('basicSalary');

            // In a real application, you would fetch the basic pay from database
            // For now, we'll use a simple mapping
            employeeSelect.addEventListener('change', function() {
                if (this.value !== 'custom') {
                    // Simulate fetching basic pay - in real app, use AJAX
                    const sampleSalaries = {
                        '1': 85000,
                        '2': 65000,
                        '3': 35000,
                        '4': 28000,
                        '5': 25000,
                        '6': 28000,
                        '7': 25000,
                        '8': 28000,
                        '9': 15000
                    };

                    if (sampleSalaries[this.value]) {
                        basicSalaryInput.value = sampleSalaries[this.value];
                    }
                }
            });

            // Form validation
            const form = document.getElementById('overtimeForm');
            form.addEventListener('submit', function(e) {
                const overtimeHours = document.querySelector('input[name="overtime_hours"]').value;
                if (parseFloat(overtimeHours) <= 0) {
                    e.preventDefault();
                    alert('Please enter overtime hours greater than 0.');
                    return false;
                }

                // Handle custom premium rate
                const premiumRate = document.querySelector('select[name="premium_rate"]');
                if (premiumRate.value === 'custom') {
                    const customRate = document.querySelector('input[name="custom_premium_rate"]').value;
                    if (!customRate || customRate < 100) {
                        e.preventDefault();
                        alert('Please enter a valid custom premium rate (minimum 100%).');
                        return false;
                    }
                    // Create hidden input to submit custom rate
                    const hiddenInput = document.createElement('input');
                    hiddenInput.type = 'hidden';
                    hiddenInput.name = 'premium_rate';
                    hiddenInput.value = customRate;
                    form.appendChild(hiddenInput);
                }
            });
        });
    </script>
</body>

</html>
<?php ob_end_flush(); ?>