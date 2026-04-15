<?php
require_once 'config.php';
requireLogin();

// Fix: Proper PDO queries with error handling
try {
    // Total Sales (from quotations)
    $total_sales = $pdo->query("SELECT COALESCE(SUM(total_amount), 0) as total FROM quotations")->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Total Projects
    $total_projects = $pdo->query("SELECT COUNT(*) as total FROM projects")->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Ongoing Projects
    $ongoing_projects = $pdo->query("SELECT COUNT(*) as total FROM projects WHERE status='Ongoing'")->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Inventory Stats
    $inventory_stats = $pdo->query("
        SELECT 
            COUNT(*) as total_items,
            SUM(quantity) as total_quantity,
            COALESCE(SUM(quantity * cost_price), 0) as total_value,
            SUM(CASE WHEN quantity <= min_stock THEN 1 ELSE 0 END) as low_stock_items
        FROM inventory WHERE status = 'active'
    ")->fetch(PDO::FETCH_ASSOC);
    
    $total_items = $inventory_stats['total_items'] ?? 0;
    $total_quantity = $inventory_stats['total_quantity'] ?? 0;
    $inventory_value = $inventory_stats['total_value'] ?? 0;
    $low_stock_items = $inventory_stats['low_stock_items'] ?? 0;
    
} catch (PDOException $e) {
    // Fallback values if DB error
    $total_sales = $total_projects = $ongoing_projects = 0;
    $total_items = $total_quantity = $inventory_value = $low_stock_items = 0;
}

// Recent Projects - Added error handling
try {
    $recent_projects = $pdo->query("SELECT * FROM projects ORDER BY created_at DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $recent_projects = [];
}

// Recent Inventory Items (Low Stock Priority) - Added error handling
try {
    $recent_inventory = $pdo->query("
        SELECT * FROM inventory 
        WHERE status = 'active' 
        ORDER BY 
            CASE WHEN quantity <= min_stock THEN 1 ELSE 2 END, 
            updated_at DESC 
        LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $recent_inventory = [];
}

// Project Status for Chart - Added error handling
try {
    $project_status = $pdo->query("
        SELECT status, COUNT(*) as count 
        FROM projects 
        GROUP BY status
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $project_status = [];
}

// Real Sales Trend Data (Last 30 days)
try {
    $sales_trend = $pdo->query("
        SELECT DATE(created_at) as date, COALESCE(SUM(total_amount), 0) as daily_total
        FROM quotations 
        WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        GROUP BY DATE(created_at)
        ORDER BY date
    ")->fetchAll(PDO::FETCH_ASSOC);

    $sales_labels = [];
    $sales_data = [];
    foreach ($sales_trend as $day) {
        $sales_labels[] = date('M j', strtotime($day['date']));
        $sales_data[] = (float)$day['daily_total'];
    }
    
    // Ensure we have at least 7 data points for the chart
    while (count($sales_data) < 7) {
        $sales_data[] = 0;
        $sales_labels[] = 'N/A';
    }
} catch (PDOException $e) {
    $sales_labels = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul'];
    $sales_data = [0, 0, 0, 0, 0, 0, 0];
}

$sales_labels_json = json_encode($sales_labels);
$sales_data_json = json_encode($sales_data);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ERP Dashboard</title>
    <link rel="stylesheet" href="assets/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 1.5rem; margin: 2rem 0; }
        .stat-card { background: white; padding: 1.5rem; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); text-align: center; transition: transform 0.2s; }
        .stat-card:hover { transform: translateY(-2px); }
        .stat-icon { font-size: 2.5rem; margin-bottom: 0.5rem; }
        .stat-card.success .stat-icon { color: #28a745; }
        .stat-card.primary .stat-icon { color: #007bff; }
        .stat-card.warning .stat-icon { color: #ffc107; }
        .stat-card.danger .stat-icon { color: #dc3545; }
        .stat-card.info .stat-icon { color: #17a2b8; }
        .stat-card.secondary .stat-icon { color: #6c757d; }
        .stat-value { font-size: 2rem; font-weight: bold; margin: 0.5rem 0; }
        .stat-card h3 { margin: 0 0 1rem 0; color: #666; font-size: 1rem; }
        
        .charts-grid, .recent-grid { 
            display: grid; 
            grid-template-columns: repeat(auto-fit, minmax(400px, 1fr)); 
            gap: 1.5rem; 
            margin: 2rem 0; 
        }
        
        .chart-card { background: white; padding: 1.5rem; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
        .chart-card h3 { margin-top: 0; }
        
        .quick-actions { 
            display: grid; 
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); 
            gap: 1rem; 
            margin: 2rem 0; 
            padding: 1.5rem;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 16px;
        }
        .quick-actions .btn { 
            padding: 1.5rem 1rem; 
            font-size: 1rem; 
            font-weight: 500;
            display: flex; 
            flex-direction: column; 
            align-items: center; 
            gap: 0.75rem;
            min-height: 90px;
            background: rgba(255,255,255,0.95) !important;
            backdrop-filter: blur(10px);
            border: 2px solid rgba(255,255,255,0.3);
            transition: all 0.3s ease;
            color: #333 !important;
        }
        .quick-actions .btn:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.2);
            border-color: rgba(255,255,255,0.6);
        }
        .quick-actions .btn i { font-size: 1.5rem; }
        .quick-actions .btn small { font-size: 0.8rem; opacity: 0.8; }
        
        .recent-item { display: flex; align-items: center; padding: 1rem; border: 1px solid #eee; border-radius: 8px; margin-bottom: 0.5rem; transition: all 0.2s; }
        .recent-item:hover { box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .recent-item.low-stock { border-left: 4px solid #dc3545; background: #fff5f5; }
        .item-info { flex: 1; margin-left: 1rem; }
        .item-name { font-weight: bold; margin-bottom: 0.25rem; }
        .item-meta { font-size: 0.9rem; color: #666; }
        .stock-low { color: #dc3545; font-weight: bold; }
        
        .alert { padding: 1rem; border-radius: 8px; margin: 1rem 0; }
        .alert-warning { background: #fff3cd; border: 1px solid #ffeaa7; color: #856404; }
        
        .header-section {
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
            gap: 1rem;
        }
        
        @media (max-width: 768px) {
            .charts-grid, .recent-grid { grid-template-columns: 1fr; }
            .quick-actions { 
                grid-template-columns: repeat(2, 1fr); 
                padding: 1rem;
                margin: 1rem 0;
            }
        }
        @media (max-width: 480px) {
            .quick-actions { grid-template-columns: 1fr; }
            .header-section { flex-direction: column; text-align: center; }
        }
    </style>
</head>
<body>
    <div class="nav-user">
        <?php if($_SESSION['role']=='admin'): ?>
            <a href="users.php" class="btn btn-sm btn-warning">
                <i class="fas fa-users-cog"></i> Users
            </a>
        <?php endif; ?>
        <a href="logout.php" class="btn btn-sm btn-danger">Logout</a>
    </div>

    <div class="container">
        <!-- HEADER -->
        <div class="header-section">
            <h1><i class="fas fa-chart-line"></i> Dashboard Overview</h1>
            <div>
                <span class="badge badge-success">Welcome, <?php echo htmlspecialchars($_SESSION['username'] ?? 'User'); ?></span>
            </div>
        </div>
        
        <!-- QUICK ACTIONS - MOVED TO TOP -->
        <div class="quick-actions">
            <a href="projects.php" class="btn btn-primary">
                <i class="fas fa-building"></i>
                <span>Manage Projects</span>
            </a>
            <a href="quotations.php" class="btn btn-success">
                <i class="fas fa-file-invoice"></i>
                <span>Quotations</span>
            </a>
            <a href="inventory.php" class="btn btn-info">
                <i class="fas fa-boxes"></i>
                <span>Inventory<br><small>(<?php echo $low_stock_items; ?> Low)</small></span>
            </a>
            <a href="personnel.php" class="btn btn-warning">
                <i class="fas fa-users"></i>
                <span>Employee</span>
            </a>
            <a href="budget.php" class="btn btn-dark">
                <i class="fas fa-calculator"></i>
                <span>Budgets</span>
            </a>
            <a href="reports.php" class="btn btn-secondary">
                <i class="fas fa-chart-bar"></i>
                <span>Reports</span>
            </a>
        </div>

        <?php if ($low_stock_items > 3): ?>
            <div class="alert alert-warning">
                <i class="fas fa-exclamation-triangle"></i>
                <strong><?php echo $low_stock_items; ?> items</strong> have low stock! 
                <a href="inventory.php?low_stock=1" class="btn btn-sm btn-warning">Check Now</a>
            </div>
        <?php endif; ?>

        <!-- Quick Statistics -->
        <div class="stats-grid">
            <div class="stat-card primary">
                <div class="stat-icon"><i class="fas fa-dollar-sign"></i></div>
                <h3>Total Sales</h3>
                <div class="stat-value">₱<?php echo number_format($total_sales, 2); ?></div>
            </div>
            
            <div class="stat-card success">
                <div class="stat-icon"><i class="fas fa-building"></i></div>
                <h3>Total Projects</h3>
                <div class="stat-value"><?php echo number_format($total_projects); ?></div>
            </div>
            
            <div class="stat-card warning">
                <div class="stat-icon"><i class="fas fa-play-circle"></i></div>
                <h3>Ongoing Projects</h3>
                <div class="stat-value"><?php echo number_format($ongoing_projects); ?></div>
            </div>
            
            <div class="stat-card danger">
                <div class="stat-icon"><i class="fas fa-exclamation-triangle"></i></div>
                <h3>Low Stock Items</h3>
                <div class="stat-value"><?php echo $low_stock_items; ?></div>
            </div>
            
            <div class="stat-card info">
                <div class="stat-icon"><i class="fas fa-boxes"></i></div>
                <h3>Total Items</h3>
                <div class="stat-value"><?php echo number_format($total_items); ?></div>
            </div>
            
            <div class="stat-card secondary">
                <div class="stat-icon"><i class="fas fa-coins"></i></div>
                <h3>Inventory Value</h3>
                <div class="stat-value">₱<?php echo number_format($inventory_value, 2); ?></div>
            </div>
        </div>

        <!-- Charts & Recent Activity -->
        <div class="charts-grid">
            <!-- Sales Chart -->
            <div class="chart-card">
                <h3><i class="fas fa-chart-line"></i> Sales Trend (Last 30 Days)</h3>
                <canvas id="salesChart" height="200"></canvas>
            </div>
            
            <!-- Project Status Chart -->
            <div class="chart-card">
                <h3><i class="fas fa-chart-pie"></i> Project Status Distribution</h3>
                <canvas id="statusChart" height="200"></canvas>
            </div>
        </div>

        <!-- Recent Activity - FIXED STRUCTURE -->
        <div class="recent-grid">
            <!-- Recent Projects -->
            <div class="chart-card">
                <h3><i class="fas fa-building"></i> Recent Projects (5)</h3>
                <?php if (empty($recent_projects)): ?>
                    <div style="text-align: center; padding: 2rem; color: #666;">
                        <i class="fas fa-building" style="font-size: 3rem; margin-bottom: 1rem;"></i>
                        <p>No projects yet</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($recent_projects as $project): ?>
                        <div class="recent-item">
                            <div style="font-size: 2rem; color: #007bff;">📋</div>
                            <div class="item-info">
                                <div class="item-name"><?php echo htmlspecialchars($project['name']); ?></div>
                                <div class="item-meta">
                                    <?php echo date('M j, Y', strtotime($project['created_at'])); ?> 
                                    - <span class="badge badge-<?php 
                                        echo $project['status']=='Ongoing' ? 'warning' : 
                                             ($project['status']=='Completed' ? 'success' : 'secondary');
                                    ?>"><?php echo htmlspecialchars($project['status']); ?></span>
                                </div>
                            </div>
                            <a href="projects.php?project_id=<?php echo $project['id']; ?>" class="btn btn-sm btn-primary">View</a>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- Recent Inventory - FIXED WITH PROPER CONTAINER -->
            <div class="chart-card">
                <h3><i class="fas fa-boxes"></i> Recent Inventory <span class="badge badge-danger"><?php echo $low_stock_items; ?></span></h3>
                <?php if (empty($recent_inventory)): ?>
                    <div style="text-align: center; padding: 2rem; color: #666;">
                        <i class="fas fa-boxes" style="font-size: 3rem; margin-bottom: 1rem;"></i>
                        <p>No inventory items</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($recent_inventory as $item): 
                        $isLowStock = $item['quantity'] <= ($item['min_stock'] ?? 0);
                    ?>
                        <div class="recent-item <?php echo $isLowStock ? 'low-stock' : ''; ?>">
                            <div style="font-size: 2rem; color: #28a745;">
                                <?php echo !empty($item['image']) ? '🖼️' : '📦'; ?>
                            </div>
                            <div class="item-info">
                                <div class="item-name"><?php echo htmlspecialchars($item['name']); ?></div>
                                <div class="item-meta">
                                    <span class="<?php echo $isLowStock ? 'stock-low' : ''; ?>">
                                        <?php echo number_format($item['quantity']); ?> <?php echo htmlspecialchars($item['unit'] ?? 'pcs'); ?>
                                    </span>
                                    <?php if ($isLowStock): ?>
                                        <span style="color: #dc3545;">• LOW STOCK</span>
                                    <?php endif; ?>
                                    - ₱<?php echo number_format($item['cost_price'] ?? 0, 2); ?>
                                </div>
                            </div>
                            <div>
                                <a href="inventory_edit.php?id=<?php echo $item['id']; ?>" class="btn btn-sm btn-warning" title="Edit">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <a href="inventory_adjust.php?id=<?php echo $item['id']; ?>" class="btn btn-sm btn-info" title="Adjust Stock">
                                    <i class="fas fa-sync-alt"></i>
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>