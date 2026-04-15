<?php
require_once 'config.php';

if (isLoggedIn()) {
    header('Location: dashboard.php');
    exit();
}

if ($_POST) {
    if (isset($_POST['login'])) {
        // Login logic
        $username = $_POST['username'];
        $password = $_POST['password'];
        
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        
        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];
            header('Location: dashboard.php');
            exit();
        } else {
            $login_error = "Invalid credentials!";
        }
    } elseif (isset($_POST['register'])) {
        // Register logic
        $username = trim($_POST['reg_username']);
        $password = $_POST['reg_password'];
        $confirm_password = $_POST['reg_confirm_password'];
        
        $errors = [];
        
        // Validate inputs
        if (empty($username) || strlen($username) < 3) {
            $errors[] = "Username must be at least 3 characters long.";
        }
        
        if (empty($password) || strlen($password) < 6) {
            $errors[] = "Password must be at least 6 characters long.";
        }
        
        if ($password !== $confirm_password) {
            $errors[] = "Passwords do not match.";
        }
        
        // Check if username exists
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            $errors[] = "Username already exists.";
        }
        
        if (empty($errors)) {
            // Create user
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO users (username, password, role, created_at) VALUES (?, ?, 'user', NOW())");
            if ($stmt->execute([$username, $hashed_password])) {
                $register_success = "Registration successful! You can now login.";
            } else {
                $errors[] = "Registration failed. Please try again.";
            }
        }
        
        if (!empty($errors)) {
            $register_error = implode('<br>', $errors);
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>ERP System - Login</title>
    <link rel="stylesheet" href="assets/style.css">
    <style>
        .register-section {
            margin-top: 30px;
            padding-top: 30px;
            border-top: 1px solid #ddd;
        }
        .register-section h3 {
            color: #333;
            margin-bottom: 20px;
        }
        .tab-buttons {
            display: flex;
            margin-bottom: 20px;
            border-bottom: 2px solid #eee;
        }
        .tab-btn {
            flex: 1;
            padding: 12px;
            background: none;
            border: none;
            cursor: pointer;
            font-size: 16px;
            color: #666;
            border-bottom: 3px solid transparent;
            transition: all 0.3s;
        }
        .tab-btn.active {
            color: #007bff;
            border-bottom-color: #007bff;
            font-weight: bold;
        }
        .tab-content {
            display: none;
        }
        .tab-content.active {
            display: block;
        }
        .alert-success {
            background-color: #d4edda;
            color: #155724;
            padding: 12px;
            border-radius: 5px;
            border: 1px solid #c3e6cb;
            margin-bottom: 20px;
        }
    </style>
</head>
<body class="login-body">
    <div class="login-container">
        <h2>ERP System</h2>
        <p>Construction Project Management</p>
        
        <!-- Tab Buttons -->
        <div class="tab-buttons">
            <button type="button" class="tab-btn active" onclick="showTab('login')">Login</button>
            <button type="button" class="tab-btn" onclick="showTab('register')">Register</button>
        </div>
        
        <!-- Login Tab -->
        <div id="login-tab" class="tab-content active">
            <?php if (isset($login_error)): ?>
                <div class="alert alert-error"><?php echo $login_error; ?></div>
            <?php endif; ?>
            
            <form method="POST">
                <input type="hidden" name="login" value="1">
                <div class="form-group">
                    <label>Username</label>
                    <input type="text" name="username" required>
                </div>
                <div class="form-group">
                    <label>Password</label>
                    <input type="password" name="password" required>
                </div>
                <button type="submit" class="btn btn-primary">Login</button>
            </form>
        </div>
        
        <!-- Register Tab -->
        <div id="register-tab" class="tab-content">
            <?php if (isset($register_success)): ?>
                <div class="alert alert-success"><?php echo $register_success; ?></div>
            <?php endif; ?>
            <?php if (isset($register_error)): ?>
                <div class="alert alert-error"><?php echo $register_error; ?></div>
            <?php endif; ?>
            
            <form method="POST">
                <input type="hidden" name="register" value="1">
                <div class="form-group">
                    <label>Username</label>
                    <input type="text" name="reg_username" required minlength="3">
                </div>
                <div class="form-group">
                    <label>Password</label>
                    <input type="password" name="reg_password" required minlength="6">
                </div>
                <div class="form-group">
                    <label>Confirm Password</label>
                    <input type="password" name="reg_confirm_password" required minlength="6">
                </div>
                <button type="submit" class="btn btn-primary">Register</button>
            </form>
        </div>
        
        <div class="login-info">
        </div>
    </div>

    <script>
        function showTab(tabName) {
            // Hide all tab contents
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.remove('active');
            });
            
            // Remove active class from all tab buttons
            document.querySelectorAll('.tab-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            
            // Show selected tab
            document.getElementById(tabName + '-tab').classList.add('active');
            event.target.classList.add('active');
        }
    </script>
</body>
</html>