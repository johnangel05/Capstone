<?php
require_once 'config.php';
requireLogin();

$search = $_GET['search'] ?? '';
$category = $_GET['category'] ?? '';
$low_stock = isset($_GET['low_stock']) ? true : false;
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

// Build WHERE conditions and parameters properly
$where_conditions = ["status = 'active'"];
$params = [];

// Search
if ($search) {
    $where_conditions[] = "(name LIKE ? OR sku LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

// Category filter
if ($category) {
    $where_conditions[] = "category = ?";
    $params[] = $category;
}

// Low stock filter
if ($low_stock) {
    $where_conditions[] = "quantity <= min_stock";
}

$where_clause = implode(' AND ', $where_conditions);

// Get items - FIXED QUERY
$query = "SELECT * FROM inventory WHERE $where_clause ORDER BY name LIMIT :limit OFFSET :offset";
$stmt = $pdo->prepare($query);

// Bind parameters properly
foreach ($params as $index => $param) {
    $stmt->bindValue($index + 1, $param);
}
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get total count for pagination - FIXED
$count_query = "SELECT COUNT(*) FROM inventory WHERE $where_clause";
$count_stmt = $pdo->prepare($count_query);
foreach ($params as $index => $param) {
    $count_stmt->bindValue($index + 1, $param);
}
$count_stmt->execute();
$totalItems = $count_stmt->fetchColumn();
$totalPages = ceil($totalItems / $limit);

// Get categories
$categories = $pdo->query("SELECT DISTINCT category FROM inventory WHERE status = 'active' ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory - ERP System</title>
    <link rel="stylesheet" href="assets/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Same styles as before */
        .item-image { width: 40px; height: 40px; object-fit: cover; border-radius: 4px; }
        .no-image { width: 40px; height: 40px; display: flex; align-items: center; justify-content: center; background: #f5f5f5; border-radius: 4px; color: #999; }
        .low-stock { color: #dc3545; font-weight: bold; }
        .stock { font-size: 0.9em; }
        .badge { padding: 4px 8px; border-radius: 12px; font-size: 0.8em; background: #007bff; color: white; }
        .btn-group { display: flex; gap: 4px; }
        .filter-form .form-row { display: flex; gap: 1rem; flex-wrap: wrap; align-items: end; }
        .empty-state { text-align: center; padding: 4rem 2rem; color: #666; }
        .pagination { display: flex; justify-content: center; gap: 8px; margin-top: 2rem; }
        .page-link { padding: 8px 12px; border: 1px solid #ddd; text-decoration: none; border-radius: 4px; color: #333; }
        .page-link.active, .page-link:hover { background: #007bff; color: white; }
        .table-responsive { overflow-x: auto; }
        .header-actions { display: flex; gap: 1rem; flex-wrap: wrap; }
        @media (max-width: 768px) { .filter-form .form-row { flex-direction: column; } }
    </style>
</head>
<body>
    <div class="nav-user">
        <?php if ($_SESSION['role'] == 'admin'): ?>
            <a href="users.php" class="btn btn-sm btn-warning">
                <i class="fas fa-users-cog"></i> Users
            </a>
        <?php endif; ?>
        <a href="dashboard.php" class="btn btn-sm btn-info">Dashboard</a>
        <a href="logout.php" class="btn btn-sm btn-danger">Logout</a>
    </div>

    <div class="container">
        <div class="header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;">
            <h1><i class="fas fa-boxes"></i> Inventory Management (<?php echo number_format($totalItems); ?> items)</h1>
            <div class="header-actions">
                <a href="inventory_add.php" class="btn btn-primary">
                    <i class="fas fa-plus"></i> Add Item
                </a>
                <a href="inventory_movements.php" class="btn btn-info">
                    <i class="fas fa-exchange-alt"></i> Movements
                </a>
            </div>
        </div>

        <!-- Filters -->
        <div class="card" style="margin-bottom: 1.5rem;">
            <form method="GET" class="filter-form">
                <div class="form-row">
                    <div class="form-group" style="min-width: 200px;">
                        <label>Search</label>
                        <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Item name or SKU">
                    </div>
                    <div class="form-group" style="min-width: 180px;">
                        <label>Category</label>
                        <select name="category">
                            <option value="">All Categories</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo $category === $cat ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label style="visibility: hidden;">Filters</label>
                        <label style="display: flex; align-items: center; gap: 0.5rem;">
                            <input type="checkbox" name="low_stock" <?php echo $low_stock ? 'checked' : ''; ?>>
                            <span>Low Stock Only</span>
                        </label>
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn btn-secondary" style="margin-top: 1.5rem;">
                            <i class="fas fa-filter"></i> Filter
                        </button>
                        <a href="inventory.php" class="btn btn-outline" style="margin-top: 1.5rem;">Clear</a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Low Stock Alert -->
        <?php if ($low_stock && $items): ?>
            <div class="alert alert-warning" style="margin-bottom: 1.5rem;">
                <i class="fas fa-exclamation-triangle"></i>
                Showing <?php echo count($items); ?> items with low stock. <strong>Reorder recommended!</strong>
            </div>
        <?php endif; ?>

        <!-- Inventory Table -->
        <div class="table-container">
            <?php if (empty($items)): ?>
                <div class="empty-state">
                    <i class="fas fa-boxes" style="font-size: 4rem; color: #ddd; margin-bottom: 1rem;"></i>
                    <h3>No items found</h3>
                    <p><?php echo $search || $category ? 'Try adjusting your filters or add new items.' : 'Get started by adding your first inventory item.'; ?></p>
                    <a href="inventory_add.php" class="btn btn-primary">+ Add First Item</a>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table style="min-width: 800px;">
                        <thead>
                            <tr>
                                <th style="width: 60px;">Image</th>
                                <th style="width: 120px;">SKU</th>
                                <th>Item Name</th>
                                <th style="width: 120px;">Category</th>
                                <th style="width: 120px;">Stock</th>
                                <th style="width: 100px;">Cost</th>
                                <th style="width: 100px;">Sell</th>
                                <th style="width: 120px;">Supplier</th>
                                <th style="width: 150px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $item): 
                                $stockClass = $item['quantity'] <= $item['min_stock'] ? 'low-stock' : '';
                                $profitMargin = $item['selling_price'] > 0 ? round((($item['selling_price'] - $item['cost_price']) / $item['cost_price'] * 100), 1) : 0;
                            ?>
                            <tr>
                                <td>
                                    <?php if ($item['image']): ?>
                                        <img src="<?php echo htmlspecialchars($item['image']); ?>" alt="Item" class="item-image" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
                                        <div class="no-image" style="display: none;"><i class="fas fa-box"></i></div>
                                    <?php else: ?>
                                        <div class="no-image"><i class="fas fa-box"></i></div>
                                    <?php endif; ?>
                                </td>
                                <td><strong><?php echo htmlspecialchars($item['sku']); ?></strong></td>
                                <td><?php echo htmlspecialchars($item['name']); ?></td>
                                <td>
                                    <span class="badge"><?php echo htmlspecialchars($item['category']); ?></span>
                                </td>
                                <td>
                                    <span class="stock <?php echo $stockClass; ?>">
                                        <?php echo number_format($item['quantity']); ?> 
                                        <small><?php echo htmlspecialchars($item['unit']); ?></small>
                                    </span>
                                    <?php if ($item['quantity'] <= $item['min_stock']): ?>
                                        <br><small style="color: #dc3545;">⚠️ Below min (<?php echo $item['min_stock']; ?>)</small>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: right;">₱<?php echo number_format($item['cost_price'], 2); ?></td>
                                <td style="text-align: right;">
                                    ₱<?php echo number_format($item['selling_price'], 2); ?>
                                    <?php if ($profitMargin > 0): ?>
                                        <br><small style="color: #28a745;"><?php echo $profitMargin; ?>% margin</small>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($item['supplier'] ?? '-'); ?></td>
                                <td>
                                    <div class="btn-group">
                                        <a href="inventory_view.php?id=<?php echo $item['id']; ?>" class="btn btn-sm btn-primary" title="View">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <a href="inventory_edit.php?id=<?php echo $item['id']; ?>" class="btn btn-sm btn-warning" title="Edit">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <a href="inventory_adjust.php?id=<?php echo $item['id']; ?>" class="btn btn-sm btn-info" title="Adjust Stock">
                                            <i class="fas fa-sync-alt"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                    <div class="pagination">
                        <?php if ($page > 1): ?>
                            <a href="?page=<?php echo $page-1; ?>&search=<?php echo urlencode($search); ?>&category=<?php echo urlencode($category); ?>&low_stock=<?php echo $low_stock ? 1 : 0; ?>" class="page-link">« Prev</a>
                        <?php endif; ?>
                        
                        <?php 
                        $startPage = max(1, $page - 2);
                        $endPage = min($totalPages, $page + 2);
                        for ($i = $startPage; $i <= $endPage; $i++): 
                        ?>
                            <a href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&category=<?php echo urlencode($category); ?>&low_stock=<?php echo $low_stock ? 1 : 0; ?>" 
                               class="page-link <?php echo $i == $page ? 'active' : ''; ?>">
                                <?php echo $i; ?>
                            </a>
                        <?php endfor; ?>
                        
                        <?php if ($page < $totalPages): ?>
                            <a href="?page=<?php echo $page+1; ?>&search=<?php echo urlencode($search); ?>&category=<?php echo urlencode($category); ?>&low_stock=<?php echo $low_stock ? 1 : 0; ?>" class="page-link">Next »</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>