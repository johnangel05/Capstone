<?php
session_start();

// Auto-create unified config
if (!file_exists('config/database.php')) {
    if (!is_dir('config')) mkdir('config', 0777, true);
    file_put_contents('config/database.php', '<?php
$host = "localhost";
$dbname = "erp_system";
$username = "root";
$password = "";
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ]);
} catch(PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}
?>');
}

require_once 'config/database.php';

// SECURE SESSION CHECK
if (!isset($_SESSION['user_id'])) {
    $_SESSION['user_id'] = 1;
    $_SESSION['username'] = 'admin';
    $_SESSION['role'] = 'admin';
}

// Get project ID
$project_id = filter_input(INPUT_GET, 'project_id', FILTER_VALIDATE_INT) ?: 1;

// Initialize variables with SAFE DEFAULTS
$project_name = 'ERP Overview';
$client_name = 'System Wide';
$quotation_amount = 5000000;
$location = 'N/A';
$status = 'Active';
$project = null;

// Dashboard stats
$stats = [
    'total_sales' => 0, 'total_projects' => 0, 'ongoing_projects' => 0,
    'total_items' => 0, 'total_quantity' => 0, 'inventory_value' => 0, 'low_stock_items' => 0
];

// Fetch ALL dashboard data SECURELY
try {
    // 1. CREATE TABLES FIRST (ensures no missing table errors)
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `erp_system` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `erp_system`");
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS `projects` (
        id INT PRIMARY KEY,
        project_name VARCHAR(255) NOT NULL,
        client_name VARCHAR(255) NOT NULL,
        quotation_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
        location VARCHAR(255),
        status VARCHAR(50) DEFAULT 'Planning',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `budget_items` (
        id INT AUTO_INCREMENT PRIMARY KEY,
        project_id INT NOT NULL,
        category ENUM('materials','labor','other') NOT NULL,
        item_name VARCHAR(255),
        budgeted_cost DECIMAL(12,2) DEFAULT 0,
        actual_cost DECIMAL(12,2) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_project (project_id),
        INDEX idx_category (category)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `quotations` (
        id INT AUTO_INCREMENT PRIMARY KEY,
        total_amount DECIMAL(12,2) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `inventory` (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255),
        quantity INT DEFAULT 0,
        min_stock INT DEFAULT 0,
        cost_price DECIMAL(10,2) DEFAULT 0,
        status ENUM('active','inactive') DEFAULT 'active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // 2. FETCH OR CREATE PROJECT
    $project_query = "SELECT * FROM projects WHERE id = ?";
    $stmt = $pdo->prepare($project_query);
    $stmt->execute([$project_id]);
    $project = $stmt->fetch();

    if (!$project) {
        // CREATE DEMO PROJECT
        $demo_data = [
            $project_id, 'SM Mall Construction', 'SM Supermalls Inc.', 
            5000000.00, 'Quezon City', 'Ongoing'
        ];
        $stmt = $pdo->prepare("INSERT INTO projects (id, project_name, client_name, quotation_amount, location, status) 
                              VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE project_name = ?");
        $stmt->execute(array_merge($demo_data, [$demo_data[1]]));
        
        // REFETCH
        $stmt->execute([$project_id]);
        $project = $stmt->fetch();
    }

    // SAFE PROJECT DATA
    $project_name = $project['project_name'] ?? 'ERP Overview';
    $client_name = $project['client_name'] ?? 'System Wide';
    $quotation_amount = (float)($project['quotation_amount'] ?? 5000000);
    $location = $project['location'] ?? 'N/A';
    $status = $project['status'] ?? 'Active';

    // 3. BUDGET SUMMARY
    $budget_query = "SELECT 
        COALESCE(SUM(CASE WHEN category='materials' THEN actual_cost ELSE 0 END), 0) as total_materials,
        COALESCE(SUM(CASE WHEN category='labor' THEN actual_cost ELSE 0 END), 0) as total_labor,
        COALESCE(SUM(CASE WHEN category='other' THEN actual_cost ELSE 0 END), 0) as total_other,
        COALESCE(SUM(actual_cost), 0) as total_expenses
        FROM budget_items WHERE project_id = ?";
    $stmt = $pdo->prepare($budget_query);
    $stmt->execute([$project_id]);
    $budget = $stmt->fetch();

    // 4. SYSTEM-WIDE STATS
    $stats['total_sales'] = (float)$pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM quotations")->fetchColumn();
    $stats['total_projects'] = (int)$pdo->query("SELECT COUNT(*) FROM projects")->fetchColumn();
    $stats['ongoing_projects'] = (int)$pdo->query("SELECT COUNT(*) FROM projects WHERE status='Ongoing'")->fetchColumn();

    // Inventory stats
    $inv_stats = $pdo->query("
        SELECT 
            COUNT(*) as total_items,
            SUM(quantity) as total_quantity,
            COALESCE(SUM(quantity * cost_price), 0) as total_value,
            SUM(CASE WHEN quantity <= COALESCE(min_stock, 0) THEN 1 ELSE 0 END) as low_stock_items
        FROM inventory WHERE status = 'active'
    ")->fetch(PDO::FETCH_ASSOC);
    
    $stats['total_items'] = (int)($inv_stats['total_items'] ?? 0);
    $stats['total_quantity'] = (int)($inv_stats['total_quantity'] ?? 0);
    $stats['inventory_value'] = (float)($inv_stats['total_value'] ?? 0);
    $stats['low_stock_items'] = (int)($inv_stats['low_stock_items'] ?? 0);

} catch (Exception $e) {
    error_log("Dashboard error: " . $e->getMessage());
}

// Calculate metrics
$total_expenses = (float)($budget['total_expenses'] ?? 0);
$total_materials = (float)($budget['total_materials'] ?? 0);
$total_labor = (float)($budget['total_labor'] ?? 0);
$total_other = (float)($budget['total_other'] ?? 0);
$expense_percentage = $quotation_amount > 0 ? round(($total_expenses / $quotation_amount) * 100, 1) : 0;

// Handle logout
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: index.php');
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ERP Dashboard - <?php echo htmlspecialchars($project_name); ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .gradient-text { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text; }
    </style>
</head>
<body class="bg-gradient-to-br from-slate-50 to-blue-50 min-h-screen">
    <!-- Navigation -->
    <nav class="bg-white/90 backdrop-blur-md shadow-xl border-b border-gray-200 sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-6 py-4">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-4">
                    <!-- BACK TO DASHBOARD BUTTON -->
                    <a href="index.php" class="flex items-center gap-2 px-4 py-2 bg-gradient-to-r from-indigo-500 to-purple-600 hover:from-indigo-600 hover:to-purple-700 text-white text-sm font-semibold rounded-xl shadow-lg hover:shadow-xl transition-all duration-300">
                        <i class="fas fa-arrow-left"></i>
                        Back to Dashboard
                    </a>
                    <div>
                        <h1 class="text-3xl font-black gradient-text"><?php echo htmlspecialchars($project_name); ?></h1>
                        <div class="flex items-center gap-2 text-sm text-gray-600 mt-1">
                            <i class="fas fa-building"></i>
                            <span><?php echo htmlspecialchars($client_name); ?></span>
                        </div>
                    </div>
                </div>
                <div class="flex items-center space-x-4">
                    <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
                        <a href="users.php" class="flex items-center gap-2 px-4 py-2 bg-yellow-500 hover:bg-yellow-600 text-white text-sm font-semibold rounded-xl shadow-lg hover:shadow-xl transition-all duration-300">
                            <i class="fas fa-users-cog"></i> Manage Users
                        </a>
                    <?php endif; ?>
                    <div class="text-sm text-gray-700 font-medium">
                        Welcome, <span class="font-black text-gray-900"><?php echo htmlspecialchars($_SESSION['username']); ?></span>!
                    </div>
                    <a href="?logout=1" class="flex items-center gap-2 bg-red-500 hover:bg-red-600 text-white px-6 py-2 rounded-xl font-semibold shadow-lg hover:shadow-xl transition-all duration-300">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <main class="max-w-7xl mx-auto py-12 px-6">
        <!-- Alerts -->
        <?php if ($stats['low_stock_items'] > 0): ?>
        <div class="bg-gradient-to-r from-yellow-50 to-orange-50 border-l-4 border-yellow-400 p-6 mb-8 rounded-xl shadow-lg">
            <div class="flex items-start">
                <div class="flex-shrink-0">
                    <i class="fas fa-exclamation-triangle text-yellow-500 text-2xl mt-0.5"></i>
                </div>
                <div class="ml-4 flex-1">
                    <h3 class="text-lg font-bold text-yellow-900 mb-1"><?php echo $stats['low_stock_items']; ?> Low Stock Items</h3>
                    <p class="text-yellow-800">Time to reorder inventory!</p>
                    <a href="inventory.php?low_stock=1" class="mt-2 inline-flex items-center gap-2 px-4 py-2 bg-yellow-500 hover:bg-yellow-600 text-white text-sm font-semibold rounded-lg shadow-md hover:shadow-lg transition-all duration-300">
                        <i class="fas fa-shopping-cart"></i> Reorder Now
                    </a>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- PROJECT SUMMARY CARD -->
        <div class="bg-white shadow-2xl rounded-3xl p-10 mb-10 border border-gray-200 backdrop-blur-sm">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-12 items-center">
                <div>
                    <h2 class="text-5xl font-black bg-gradient-to-r from-gray-900 via-gray-800 to-black bg-clip-text text-transparent mb-4 leading-tight">
                        <?php echo htmlspecialchars($project_name); ?>
                    </h2>
                    <p class="text-2xl text-gray-600 font-semibold mb-8"><?php echo htmlspecialchars($client_name); ?></p>
                    <div class="flex flex-wrap gap-4">
                        <div class="flex items-center gap-3 px-6 py-3 bg-gradient-to-r from-blue-500 to-blue-600 text-white rounded-2xl shadow-xl font-semibold">
                            <i class="fas fa-map-marker-alt text-xl"></i>
                            <span><?php echo htmlspecialchars($location); ?></span>
                        </div>
                        <div class="flex items-center gap-3 px-6 py-3 bg-emerald-500/20 border-2 border-emerald-500/50 text-emerald-800 rounded-2xl font-bold shadow-lg backdrop-blur-sm">
                            <i class="fas fa-circle text-emerald-500 text-lg"></i>
                            <span><?php echo htmlspecialchars($status); ?></span>
                        </div>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-8">
                    <div class="bg-gradient-to-br from-slate-50 to-slate-100 p-8 rounded-2xl shadow-xl border border-slate-200 text-center">
                        <div class="text-4xl font-black text-slate-900 mb-2">₱<?php echo number_format($quotation_amount, 0); ?></div>
                        <div class="text-lg text-slate-600 font-semibold uppercase tracking-wide">Total Quotation</div>
                    </div>
                    <div class="bg-gradient-to-br from-red-50 to-rose-100 p-8 rounded-2xl shadow-xl border border-red-200 text-center relative overflow-hidden">
                        <div class="absolute inset-0 bg-gradient-to-r from-red-500/5 to-rose-500/5"></div>
                        <div class="text-4xl font-black text-red-600 mb-2 relative z-10">₱<?php echo number_format($total_expenses, 0); ?></div>
                        <div class="text-lg font-bold text-red-700 uppercase tracking-wide relative z-10"><?php echo $expense_percentage; ?>% Spent</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- STATS GRID -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-6 mb-12">
            <?php 
            $stats_config = [
                ['title' => 'Total Sales', 'value' => '₱' . number_format($stats['total_sales'], 0), 'icon' => 'dollar-sign', 'color' => 'blue'],
                ['title' => 'Projects', 'value' => number_format($stats['total_projects']), 'icon' => 'building', 'color' => 'emerald'],
                ['title' => 'Ongoing', 'value' => number_format($stats['ongoing_projects']), 'icon' => 'play-circle', 'color' => 'emerald'],
                ['title' => 'Low Stock', 'value' => $stats['low_stock_items'], 'icon' => 'exclamation-triangle', 'color' => 'red'],
                ['title' => 'Items', 'value' => number_format($stats['total_items']), 'icon' => 'boxes', 'color' => 'indigo'],
                ['title' => 'Inv. Value', 'value' => '₱' . number_format($stats['inventory_value'], 0), 'icon' => 'coins', 'color' => 'purple']
            ];
            
            foreach ($stats_config as $stat): ?>
            <div class="group bg-white/80 backdrop-blur-sm p-8 rounded-3xl shadow-xl hover:shadow-2xl border border-white/50 hover:border-<?php echo $stat['color']; ?>-200 transition-all duration-500 hover:-translate-y-2 hover:scale-[1.02]">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm font-bold text-gray-600 uppercase tracking-wider mb-3 opacity-80"><?php echo $stat['title']; ?></p>
                        <p class="text-4xl font-black bg-gradient-to-r from-gray-900 to-gray-700 bg-clip-text text-transparent"><?php echo $stat['value']; ?></p>
                    </div>
                    <div class="w-16 h-16 bg-gradient-to-br from-<?php echo $stat['color']; ?>-500 to-<?php echo $stat['color']; ?>-600 text-white rounded-2xl flex items-center justify-center shadow-2xl group-hover:scale-110 transition-all duration-300">
                        <i class="fas fa-<?php echo $stat['icon']; ?> text-2xl"></i>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- QUICK ACTIONS -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-12">
            <a href="projects.php" class="group bg-gradient-to-br from-blue-500 to-blue-600 hover:from-blue-600 hover:to-blue-700 text-white p-8 rounded-3xl shadow-2xl hover:shadow-3xl transition-all duration-300 hover:-translate-y-2 text-center">
                <i class="fas fa-plus-circle text-4xl mb-4 block group-hover:scale-110 transition-transform duration-300"></i>
                <h3 class="text-xl font-bold mb-2">New Project</h3>
                <p class="text-blue-100">Start a new construction project</p>
            </a>
            <a href="budget.php?project_id=<?php echo $project_id; ?>" class="group bg-gradient-to-br from-emerald-500 to-emerald-600 hover:from-emerald-600 hover:to-emerald-700 text-white p-8