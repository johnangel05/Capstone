<?php
require_once 'config.php';
requireLogin();

$item = null;
$errors = [];
$success = null;
$isEdit = isset($_GET['id']);

if ($isEdit) {
    $id = (int)$_GET['id'];
    $stmt = $pdo->prepare("SELECT * FROM inventory WHERE id = ?");
    $stmt->execute([$id]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$item) {
        $errors[] = "Item not found.";
    }
}

if ($_POST) {
    $name = trim($_POST['name']);
    $sku = strtoupper(trim($_POST['sku']));
    $category = trim($_POST['category']);
    $description = trim($_POST['description']);
    $unit = trim($_POST['unit']);
    $quantity = (int)$_POST['quantity'];
    $min_stock = (int)$_POST['min_stock'];
    $cost_price = (float)$_POST['cost_price'];
    $selling_price = (float)$_POST['selling_price'];
    $supplier = trim($_POST['supplier']);
    $barcode = trim($_POST['barcode']);
    
    // Validation
    if (empty($name)) $errors[] = "Name is required.";
    if (empty($sku)) $errors[] = "SKU is required.";
    if (strlen($sku) > 100) $errors[] = "SKU too long.";
    if ($cost_price <= 0) $errors[] = "Cost price must be positive.";
    if ($selling_price <= 0) $errors[] = "Selling price must be positive.";
    if ($quantity < 0) $errors[] = "Quantity cannot be negative.";
    
    // Check SKU uniqueness (if not editing or SKU changed)
    if (empty($errors)) {
        $skuCheck = $pdo->prepare("SELECT id FROM inventory WHERE sku = ? AND (id != ? OR id IS NULL)");
        $skuCheck->execute([$sku, $isEdit ? $id : null]);
        if ($skuCheck->fetch()) {
            $errors[] = "SKU already exists.";
        }
    }
    
    if (empty($errors)) {
        if ($isEdit) {
            $stmt = $pdo->prepare("UPDATE inventory SET name=?, sku=?, category=?, description=?, unit=?, quantity=?, min_stock=?, cost_price=?, selling_price=?, supplier=?, barcode=?, status=? WHERE id=?");
            $stmt->execute([$name, $sku, $category, $description, $unit, $quantity, $min_stock, $cost_price, $selling_price, $supplier, $barcode, $_POST['status'], $id]);
            $success = "Item updated successfully!";
        } else {
            $stmt = $pdo->prepare("INSERT INTO inventory (name, sku, category, description, unit, quantity, min_stock, cost_price, selling_price, supplier, barcode, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$name, $sku, $category, $description, $unit, $quantity, $min_stock, $cost_price, $selling_price, $supplier, $barcode, $_POST['status']]);
            $success = "Item added successfully!";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $isEdit ? 'Edit' : 'Add'; ?> Item - Inventory</title>
    <link rel="stylesheet" href="assets/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="nav-user">
        <a href="inventory.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Back to Inventory</a>
        <?php if ($_SESSION['role'] == 'admin'): ?>
            <a href="users.php" class="btn btn-sm btn-warning">Users</a>
        <?php endif; ?>
        <a href="logout.php" class="btn btn-sm btn-danger">Logout</a>
    </div>

    <div class="container">
        <h1><?php echo $isEdit ? 'Edit' : 'Add New'; ?> Inventory Item</h1>
        
        <?php if (!empty($errors)): ?>
            <?php foreach ($errors as $error): ?>
                <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
            <?php endforeach; ?>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php if (!$isEdit): ?>
                <a href="inventory.php" class="btn btn-primary">View All Items</a>
            <?php endif; ?>
        <?php endif; ?>

        <?php if (empty($errors) || $isEdit): ?>
        <form method="POST" enctype="multipart/form-data" class="inventory-form">
            <div class="form-row">
                <div class="form-group">
                    <label for="name">Item Name *</label>
                    <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($item['name'] ?? $_POST['name'] ?? ''); ?>" required>
                </div>
                <div class="form-group">
                    <label for="sku">SKU *</label>
                    <input type="text" id="sku" name="sku" value="<?php echo htmlspecialchars($item['sku'] ?? $_POST['sku'] ?? ''); ?>" maxlength="100" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="category">Category *</label>
                    <input type="text" id="category" name="category" value="<?php echo htmlspecialchars($item['category'] ?? $_POST['category'] ?? ''); ?>" required>
                </div>
                <div class="form-group">
                    <label for="unit">Unit</label>
                    <input type="text" id="unit" name="unit" value="<?php echo htmlspecialchars($item['unit'] ?? $_POST['unit'] ?? 'pcs'); ?>" placeholder="pcs, kg, liter, etc.">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="quantity">Current Stock</label>
                    <input type="number" id="quantity" name="quantity" min="0" value="<?php echo htmlspecialchars($item['quantity'] ?? $_POST['quantity'] ?? 0); ?>">
                </div>
                <div class="form-group">
                    <label for="min_stock">Minimum Stock</label>
                    <input type="number" id="min_stock" name="min_stock" min="0" value="<?php echo htmlspecialchars($item['min_stock'] ?? $_POST['min_stock'] ?? 0); ?>">
                </div>
            </div>

            <div class="form