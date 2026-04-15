<?php
require_once 'config.php';
requireLogin();

// Admin only access
if ($_SESSION['role'] !== 'admin') {
    header('Location: dashboard.php?error=admin_only');
    exit();
}

$success = $error = '';

// CREATE USER
if ($_POST && isset($_POST['create_user'])) {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $role = $_POST['role'];
    
    if (empty($username) || empty($password) || strlen($password) < 6) {
        $error = "Username & password (6+ chars) required!";
    } else {
        try {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO users (username, password, role) VALUES (?, ?, ?)");
            $stmt->execute([$username, $hash, $role]);
            $success = "User '$username' created!";
        } catch (PDOException $e) {
            $error = "Username exists!";
        }
    }
}

// CHANGE PASSWORD
if ($_POST && isset($_POST['change_password'])) {
    $user_id = (int)$_POST['user_id'];
    $new_pass = $_POST['new_password'];
    
    if (strlen($new_pass) < 6) {
        $error = "Password too short!";
    } else {
        try {
            $hash = password_hash($new_pass, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->execute([$hash, $user_id]);
            $success = "Password updated!";
        } catch (PDOException $e) {
            $error = "Update failed!";
        }
    }
}

// DELETE USER
if ($_POST && isset($_POST['delete_user'])) {
    $user_id = (int)$_POST['user_id'];
    if ($user_id == $_SESSION['user_id']) {
        $error = "Cannot delete yourself!";
    } else {
        try {
            $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
            $stmt->execute([$user_id]);
            $success = "User deleted!";
        } catch (PDOException $e) {
            $error = "Delete failed!";
        }
    }
}

// GET USERS
$users = $pdo->query("SELECT id, username, role, created_at FROM users ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html>
<head>
    <title>Users - ERP System</title>
    <link rel="stylesheet" href="assets/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <nav class="navbar">
        <a href="dashboard.php" class="nav-brand"><i class="fas fa-arrow-left"></i> Dashboard</a>
        <div class="nav-user">
            Admin: <?php echo $_SESSION['username']; ?>
            <a href="logout.php" class="btn btn-sm btn-danger">Logout</a>
        </div>
    </nav>

    <div class="container">
        <h1><i class="fas fa-users-cog"></i> User Management</h1>
        
        <?php if ($success): ?><div class="alert alert-success"><?php echo $success; ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error"><?php echo $error; ?></div><?php endif; ?>

        <!-- CREATE USER FORM -->
        <div class="card">
            <h3><i class="fas fa-user-plus"></i> Create User</h3>
            <form method="POST">
                <div class="form-row">
                    <div class="form-group">
                        <label><i class="fas fa-user"></i> Username</label>
                        <input type="text" name="username" required maxlength="50">
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-lock"></i> Password</label>
                        <input type="password" name="password" required minlength="6">
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-user-tag"></i> Role</label>
                        <select name="role">
                            <option value="admin">Admin</option>
                            <option value="executive">Executive</option>
                        </select>
                    </div>
                </div>
                <button type="submit" name="create_user" class="btn btn-primary">
                    <i class="fas fa-plus"></i> Create User
                </button>
            </form>
        </div>

        <!-- USERS TABLE -->
        <div class="table-container">
            <h3><i class="fas fa-list"></i> Users (<?php echo count($users); ?>)</h3>
            <table>
                <thead>
                    <tr>
                        <th>Username</th>
                        <th>Role</th>
                        <th>Created</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($user['username']); ?></strong></td>
                        <td><span class="status status-<?php echo $user['role']; ?>"><?php echo ucfirst($user['role']); ?></span></td>
                        <td><?php echo date('M j, Y', strtotime($user['created_at'])); ?></td>
                        <td>
                            <!-- CHANGE PASSWORD -->
                            <form method="POST" style="display:inline" onsubmit="return confirm('Change password?')">
                                <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                <input type="password" name="new_password" placeholder="New pass" minlength="6" style="width:140px;padding:6px 10px;border-radius:6px;border:1px solid #f39c12;background:rgba(255,255,255,0.1);color:white;">
                                <button type="submit" name="change_password" class="btn btn-sm btn-success" title="Change Password">
                                    <i class="fas fa-key"></i>
                                </button>
                            </form>
                            <!-- DELETE (not self) -->
                            <?php if ($user['id'] != $_SESSION['user_id']): ?>
                            <form method="POST" style="display:inline" onsubmit="return confirm('Delete user?')">
                                <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                <button type="submit" name="delete_user" class="btn btn-sm btn-danger" title="Delete">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="quick-actions">
            <a href="dashboard.php" class="btn btn-secondary"><i class="fas fa-home"></i> Dashboard</a>
        </div>
    </div>
</body>
</html>