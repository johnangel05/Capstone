<?php
require_once 'config.php';
requireLogin();

$project_id = (int)($_GET['project_id'] ?? 0);
$errors = [];
$success = null;

// Validate project exists
if ($project_id <= 0) {
    $errors[] = "Invalid project ID.";
} else {
    $stmt = $pdo->prepare("SELECT * FROM projects WHERE id = ?");
    $stmt->execute([$project_id]);
    $project = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$project) {
        $errors[] = "Project not found.";
    }
}

// Handle form submission
if ($_POST && isset($_POST['add_quotation']) && empty($errors)) {
    $total_amount = filter_var($_POST['total_amount'], FILTER_VALIDATE_FLOAT);
    $target_profit = filter_var($_POST['target_profit'], FILTER_VALIDATE_FLOAT);
    $scope_work = trim($_POST['scope_work']);
    
    // Validate form data
    if ($total_amount === false || $total_amount <= 0) {
        $errors[] = "Total amount must be a valid positive number.";
    }
    if ($target_profit === false || $target_profit < 0 || $target_profit > 100) {
        $errors[] = "Target profit must be between 0 and 100%.";
    }
    if (empty($scope_work) || strlen($scope_work) > 1000) {
        $errors[] = "Scope of work is required and must be less than 1000 characters.";
    }
    
    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare("INSERT INTO quotations (project_id, total_amount, scope_work, target_profit) VALUES (?, ?, ?, ?)");
            $stmt->execute([$project_id, $total_amount, $scope_work, $target_profit]);
            $success = "Quotation added successfully!";
            
            // Refresh quotations list
            $stmt = $pdo->prepare("SELECT * FROM quotations WHERE project_id = ? ORDER BY created_at DESC");
            $stmt->execute([$project_id]);
            $quotations = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $errors[] = "Failed to add quotation. Please try again.";
        }
    }
}

// Load quotations
if (!isset($quotations) && $project_id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM quotations WHERE project_id = ? ORDER BY created_at DESC");
    $stmt->execute([$project_id]);
    $quotations = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quotations - ERP System</title>
    <link rel="stylesheet" href="assets/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="nav-user">
        <?php if (isset($_SESSION['role']) && $_SESSION['role'] == 'admin'): ?>
            <a href="users.php" class="btn btn-sm btn-warning">
                <i class="fas fa-users-cog"></i> Users
            </a>
        <?php endif; ?>
        <a href="logout.php" class="btn btn-sm btn-danger">Logout</a>
    </div>

    <div class="container">
        <div class="header">
            <h1>Quotation Management</h1>
            <h3><?php echo htmlspecialchars($project['name'] ?? 'No Project Selected'); ?></h3>
            
            <?php if (!empty($errors)): ?>
                <?php foreach ($errors as $error): ?>
                    <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>
        </div>

        <?php if ($project_id > 0 && $project): ?>
            <div class="card">
                <h3>Create New Quotation</h3>
                <form method="POST" novalidate>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="total_amount">Total Amount (₱)</label>
                            <input type="number" 
                                   id="total_amount"
                                   name="total_amount" 
                                   step="0.01" 
                                   min="0.01"
                                   value="<?php echo htmlspecialchars($_POST['total_amount'] ?? ''); ?>"
                                   required>
                        </div>
                        <div class="form-group">
                            <label for="target_profit">Target Profit (%)</label>
                            <input type="number" 
                                   id="target_profit"
                                   name="target_profit" 
                                   step="0.01" 
                                   min="0" 
                                   max="100"
                                   value="<?php echo htmlspecialchars($_POST['target_profit'] ?? ''); ?>"
                                   required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="scope_work">Scope of Work</label>
                        <textarea id="scope_work" 
                                  name="scope_work" 
                                  rows="4" 
                                  maxlength="1000"
                                  required><?php echo htmlspecialchars($_POST['scope_work'] ?? ''); ?></textarea>
                    </div>
                    <button type="submit" name="add_quotation" class="btn btn-primary">
                        <i class="fas fa-plus"></i> Create Quotation
                    </button>
                </form>
            </div>

            <div class="table-container">
                <h3>Existing Quotations (<?php echo count($quotations); ?>)</h3>
                <?php if (empty($quotations)): ?>
                    <div class="empty-state">
                        <i class="fas fa-file-invoice-dollar"></i>
                        <p>No quotations yet. Create one above!</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table>
                            <thead>
                                <tr>
                                    <th>Total Amount</th>
                                    <th>Target Profit</th>
                                    <th>Scope of Work</th>
                                    <th>Date Created</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($quotations as $quotation): ?>
                                <tr>
                                    <td><strong>₱<?php echo number_format($quotation['total_amount'], 2); ?></strong></td>
                                    <td>
                                        <span class="badge badge-success"><?php echo number_format($quotation['target_profit'], 2); ?>%</span>
                                    </td>
                                    <td><?php echo htmlspecialchars(substr($quotation['scope_work'], 0, 50)) . (strlen($quotation['scope_work']) > 50 ? '...' : ''); ?></td>
                                    <td><?php echo date('M j, Y H:i', strtotime($quotation['created_at'])); ?></td>
                                    <td>
                                        <a href="#" class="btn btn-sm btn-info">View</a>
                                        <a href="#" class="btn btn-sm btn-warning">Edit</a>
                                        <a href="#" class="btn btn-sm btn-danger" onclick="return confirm('Delete this quotation?')">Delete</a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="alert alert-warning">
                <i class="fas fa-exclamation-triangle"></i>
                Please select a valid project to manage quotations.
            </div>
        <?php endif; ?>
    </div>
</body>
</html>