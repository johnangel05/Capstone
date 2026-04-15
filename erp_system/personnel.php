<?php
require_once 'config.php';
requireLogin();

$project_id = (int)($_GET['project_id'] ?? 0);
$errors = [];
$success = '';

try {
    // Validate project exists
    $project_stmt = $pdo->prepare("SELECT * FROM projects WHERE id = ?");
    $project_stmt->execute([$project_id]);
    $project = $project_stmt->fetch();
    
    if (!$project) {
        throw new Exception("Project not found");
    }

    // Handle form submission
    if ($_POST && isset($_POST['add_employee'])) {
        $employee_name = trim($_POST['employee_name'] ?? '');
        $position = trim($_POST['position'] ?? '');
        $salary_type = $_POST['salary_type'] ?? '';
        $salary_amount = (float)($_POST['salary_amount'] ?? 0);

        // Validation
        if (empty($employee_name)) $errors[] = "Employee name is required";
        if (empty($position)) $errors[] = "Position is required";
        if (!in_array($salary_type, ['Daily', 'Monthly'])) $errors[] = "Invalid salary type";
        if ($salary_amount <= 0) $errors[] = "Salary amount must be greater than 0";

        if (empty($errors)) {
            $total_cost = $salary_type == 'Daily' ? $salary_amount * 30 : $salary_amount;
            
            $stmt = $pdo->prepare("INSERT INTO employees (project_id, employee_name, position, salary_type, salary_amount, total_cost) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$project_id, $employee_name, $position, $salary_type, $salary_amount, $total_cost]);
            $success = "Employee added successfully!";
        }
    }

    // Fetch employees
    $employees_stmt = $pdo->prepare("SELECT * FROM employees WHERE project_id = ? ORDER BY employee_name");
    $employees_stmt->execute([$project_id]);
    $employees = $employees_stmt->fetchAll();

} catch (Exception $e) {
    $errors[] = $e->getMessage();
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Employee - ERP System</title>
    <link rel="stylesheet" href="assets/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="nav-user">
        <a href="dashboard.php" class="btn btn-sm btn-secondary" title="Back to Dashboard">
            <i class="fas fa-arrow-left"></i> Dashboard
        </a>
        <?php if ($_SESSION['role'] == 'admin'): ?>
            <a href="users.php" class="btn btn-sm btn-warning">
                <i class="fas fa-users-cog"></i> Users
            </a>
        <?php endif; ?>
        <a href="logout.php" class="btn btn-sm btn-danger">Logout</a>
    </div>

    <div class="container">
        <div class="page-header">
            </a>
            <h1>Employee Management</h1>
            <h3><?php echo htmlspecialchars($project['name'] ?? 'No Project Selected'); ?></h3>
        </div>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo htmlspecialchars($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="card">
            <h3>Add Employee</h3>
            <form method="POST">
                <div class="form-row">
                    <div class="form-group">
                        <label>Employee Name</label>
                        <input type="text" name="employee_name" value="<?php echo htmlspecialchars($_POST['employee_name'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Position</label>
                        <input type="text" name="position" value="<?php echo htmlspecialchars($_POST['position'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Salary Type</label>
                        <select name="salary_type" required>
                            <option value="Daily" <?php echo ($_POST['salary_type'] ?? '') == 'Daily' ? 'selected' : ''; ?>>Daily</option>
                            <option value="Monthly" <?php echo ($_POST['salary_type'] ?? '') == 'Monthly' ? 'selected' : ''; ?>>Monthly</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Salary Amount</label>
                        <input type="number" name="salary_amount" step="0.01" min="0.01" value="<?php echo htmlspecialchars($_POST['salary_amount'] ?? ''); ?>" required>
                    </div>
                </div>
                <button type="submit" name="add_employee" class="btn btn-primary">Add Employee</button>
            </form>
        </div>

        <div class="table-container">
            <h3>Employee List (Total: ₱<?php echo number_format(array_sum(array_column($employees ?? [], 'total_cost')), 2); ?>)</h3>
            <?php if (empty($employees)): ?>
                <p>No employees assigned to this project.</p>
            <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Position</th>
                        <th>Salary Type</th>
                        <th>Salary</th>
                        <th>Total Cost</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($employees as $employee): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($employee['employee_name']); ?></td>
                        <td><?php echo htmlspecialchars($employee['position']); ?></td>
                        <td><?php echo htmlspecialchars($employee['salary_type']); ?></td>
                        <td>₱<?php echo number_format($employee['salary_amount'], 2); ?></td>
                        <td>₱<?php echo number_format($employee['total_cost'], 2); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
    </div>

    <style>
    .page-header {
        display: flex;
        align-items: center;
        gap: 15px;
        margin-bottom: 20px;
    }

    .back-btn {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 10px 15px;
        background: #6c757d;
        color: white;
        text-decoration: none;
        border-radius: 5px;
        font-size: 14px;
        transition: background 0.3s;
    }

    .back-btn:hover {
        background: #5a6268;
        color: white;
        text-decoration: none;
    }

    .back-btn i {
        font-size: 16px;
    }

    @media (max-width: 768px) {
        .page-header {
            flex-direction: column;
            align-items: flex-start;
        }
        
        .page-header h1 {
            margin-top: 10px;
        }
    }
    </style>
</body>
</html>