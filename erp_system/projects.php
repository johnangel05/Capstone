<?php
require_once 'config.php';
requireLogin();

if ($_POST && isset($_POST['add_project'])) {
    $stmt = $pdo->prepare("INSERT INTO projects (name, location, client, start_date, end_date, status, estimated_cost) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([
        $_POST['name'], $_POST['location'], $_POST['client'], 
        $_POST['start_date'], $_POST['end_date'], $_POST['status'], $_POST['estimated_cost']
    ]);
    $success = "Project added successfully!";
}

$projects = $pdo->query("SELECT * FROM projects ORDER BY created_at DESC")->fetchAll();
?>

<!DOCTYPE html>
<html>
<head>
    <title>Projects - ERP System</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <nav class="navbar">
    <a href="dashboard.php" class="nav-brand">
        <i class="fas fa-arrow-left"></i> Dashboard
    </a>
    <div class="nav-user">
        <?php if ($_SESSION['role'] == 'admin'): ?>
            <a href="users.php" class="btn btn-sm btn-warning">
                <i class="fas fa-users-cog"></i> Users
            </a>
        <?php endif; ?>
        <a href="logout.php" class="btn btn-sm btn-danger">Logout</a>
    </div>
</nav>

    <div class="container">
        <h1>Project Management</h1>
        
        <?php if (isset($success)): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>

        <div class="card">
            <h3>Add New Project</h3>
            <form method="POST">
                <div class="form-row">
                    <div class="form-group">
                        <label>Project Name</label>
                        <input type="text" name="name" required>
                    </div>
                    <div class="form-group">
                        <label>Location</label>
                        <input type="text" name="location" required>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Client</label>
                        <input type="text" name="client" required>
                    </div>
                    <div class="form-group">
                        <label>Estimated Cost</label>
                        <input type="number" name="estimated_cost" step="0.01" required>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Start Date</label>
                        <input type="date" name="start_date" required>
                    </div>
                    <div class="form-group">
                        <label>End Date</label>
                        <input type="date" name="end_date" required>
                    </div>
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status" required>
                            <option value="Planning">Planning</option>
                            <option value="Ongoing">Ongoing</option>
                            <option value="Completed">Completed</option>
                        </select>
                    </div>
                </div>
                <button type="submit" name="add_project" class="btn btn-primary">Add Project</button>
            </form>
        </div>

        <div class="table-container">
            <h3>Active Projects</h3>
            <table>
                <thead>
                    <tr>
                        <th>Project Name</th>
                        <th>Location</th>
                        <th>Client</th>
                        <th>Status</th>
                        <th>Estimated Cost</th>
                        <th>Actual Cost</th>
                        <th>Profit</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($projects as $project): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($project['name']); ?></td>
                        <td><?php echo htmlspecialchars($project['location']); ?></td>
                        <td><?php echo htmlspecialchars($project['client']); ?></td>
                        <td>
                            <span class="status status-<?php echo strtolower($project['status']); ?>">
                                <?php echo $project['status']; ?>
                            </span>
                        </td>
                        <td>₱<?php echo number_format($project['estimated_cost'], 2); ?></td>
                        <td>₱<?php echo number_format($project['actual_cost'] ?: 0, 2); ?></td>
                        <td>₱<?php echo number_format(($project['estimated_cost'] ?? 0) - ($project['actual_cost'] ?? 0), 2); ?></td>
                        <td>
                            <a href="quotations.php?project_id=<?php echo $project['id']; ?>" class="btn btn-sm btn-info">Quotation</a>
                            <a href="materials.php?project_id=<?php echo $project['id']; ?>" class="btn btn-sm btn-success">Materials</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>