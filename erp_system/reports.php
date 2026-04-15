<?php
require_once 'config.php';
requireLogin();

try {
    // COMPANY-WIDE TOTALS
    $total_projects = $pdo->query("SELECT COUNT(*) FROM projects")->fetchColumn() ?? 0;

    // Project status distribution (company-wide)
    $status_data = $pdo->query("
        SELECT 
            CASE status 
                WHEN 'planning' THEN 'Planning'
                WHEN 'ongoing' THEN 'Ongoing' 
                ELSE 'Completed'
            END as status_name,
            COUNT(*) as count
        FROM projects 
        GROUP BY status
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

    // Monthly project creation breakdown (last 12 months)
    $monthly_data = $pdo->query("
        SELECT 
            DATE_FORMAT(created_at, '%Y-%m') as month,
            COUNT(*) as projects
        FROM projects 
        WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
        GROUP BY DATE_FORMAT(created_at, '%Y-%m')
        ORDER BY month
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

    // Top performing projects (by estimated_cost)
    $top_projects = $pdo->query("
        SELECT 
            name,
            estimated_cost,
            status,
            created_at
        FROM projects 
        ORDER BY estimated_cost DESC 
        LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

} catch (PDOException $e) {
    $total_projects = 0;
    $status_data = $monthly_data = $top_projects = [];
    error_log("Reports error: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Project Reports</title>
    <link rel="stylesheet" href="assets/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root {
            --primary: #007bff;
            --success: #28a745;
            --warning: #ffc107;
            --info: #17a2b8;
            --gray: #6c757d;
        }

        .stats-grid { 
            display: grid; 
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); 
            gap: 1.5rem; 
            margin: 2rem 0; 
        }
        
        .stat-card { 
            background: white; 
            padding: 1.5rem; 
            border-radius: 12px; 
            box-shadow: 0 4px 6px rgba(0,0,0,0.1); 
            text-align: center; 
            transition: all 0.2s ease; 
            position: relative;
            overflow: hidden;
        }
        
        .stat-card:hover { 
            transform: translateY(-4px); 
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
        }
        
        .stat-card.primary::before { background: var(--primary); }
        .stat-card.success::before { background: var(--success); }
        .stat-card.warning::before { background: var(--warning); }
        .stat-card.info::before { background: var(--info); }
        
        .stat-icon { 
            font-size: 2.5rem; 
            margin-bottom: 0.5rem; 
            display: block;
        }
        
        .stat-value { 
            font-size: 2.5rem; 
            font-weight: 700; 
            margin: 0.5rem 0; 
            line-height: 1.2;
        }
        
        .stat-card h3 { 
            margin: 0 0 0.5rem 0; 
            color: #333; 
            font-size: 1.1rem; 
            font-weight: 600;
        }
        
        .stat-label {
            font-size: 0.9rem;
            color: #666;
            margin-top: 0.25rem;
            font-weight: 400;
        }
        
        .charts-container {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
            margin: 2rem 0;
        }
        
        .chart-card {
            background: white;
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        
        .chart-card h3 {
            margin: 0 0 1.5rem 0;
            color: #333;
            font-size: 1.25rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .top-projects {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            overflow: hidden;
            margin: 2rem 0;
        }
        
        .top-projects h3 {
            background: var(--primary);
            color: white;
            margin: 0;
            padding: 1rem 1.5rem;
            font-size: 1.25rem;
        }
        
        .project-item {
            padding: 1rem 1.5rem;
            border-bottom: 1px solid #eee;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .project-item:last-child {
            border-bottom: none;
        }
        
        .project-info h4 {
            margin: 0 0 0.25rem 0;
            font-size: 1rem;
        }
        
        .project-meta {
            font-size: 0.85rem;
            color: #666;
            display: flex;
            gap: 1rem;
        }
        
        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        .status-planning { background: #fff3cd; color: #856404; }
        .status-ongoing { background: #d1ecf1; color: #0c5460; }
        .status-completed { background: #d4edda; color: #155724; }
        
        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: 1fr; }
            .charts-container { grid-template-columns: 1fr; }
            .project-item { flex-direction: column; align-items: flex-start; gap: 0.5rem; }
        }
    </style>
</head>
<body>
    <div class="container">
        <h1><i class="fas fa-chart-bar"></i> Project Reports</h1>
        
        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card primary">
                <i class="fas fa-project-diagram stat-icon"></i>
                <div class="stat-value"><?php echo number_format($total_projects); ?></div>
                <h3>Total Projects</h3>
                <div class="stat-label">All projects across the company</div>
            </div>
            
            <?php if (!empty($status_data)): ?>
                <?php foreach ($status_data as $status): ?>
                <div class="stat-card <?php echo strtolower(str_replace(' ', '-', $status['status_name'])); ?>">
                    <i class="fas fa-circle stat-icon"></i>
                    <div class="stat-value"><?php echo $status['count']; ?></div>
                    <h3><?php echo $status['status_name']; ?></h3>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Charts & Top Projects -->
        <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 2rem; margin: 2rem 0;">
            <div class="charts-container">
                <div class="chart-card">
                    <h3><i class="fas fa-tasks"></i> Project Status Distribution</h3>
                    <canvas id="statusChart" height="250"></canvas>
                </div>
                
                <div class="chart-card">
                    <h3><i class="fas fa-calendar-alt"></i> Monthly Projects (12 months)</h3>
                    <canvas id="monthlyChart" height="250"></canvas>
                </div>
            </div>
            
            <!-- Top Projects -->
            <div class="top-projects">
                <h3><i class="fas fa-trophy"></i> Top 5 Projects</h3>
                <?php if (!empty($top_projects)): ?>
                    <?php foreach ($top_projects as $index => $project): ?>
                    <div class="project-item">
                        <div class="project-info">
                            <h4><?php echo htmlspecialchars($project['name']); ?></h4>
                            <div class="project-meta">
                                <span><?php echo date('M j, Y', strtotime($project['created_at'])); ?></span>
                                <span class="status-badge status-<?php echo strtolower($project['status']); ?>">
                                    <?php echo ucfirst($project['status']); ?>
                                </span>
                            </div>
                        </div>
                        <div style="font-weight: 600; color: var(--primary);">
                            #<?php echo $index + 1; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="project-item" style="text-align: center; color: #666;">
                        No projects found
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        // Status Chart
        const statusCtx = document.getElementById('statusChart').getContext('2d');
        const statusData = <?php echo json_encode($status_data); ?>;
        
        new Chart(statusCtx, {
            type: 'doughnut',
            data: {
                labels: statusData.map(item => item.status_name),
                datasets: [{
                    data: statusData.map(item => item.count),
                    backgroundColor: ['#007bff', '#28a745', '#ffc107']
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' }
                }
            }
        });

        // Monthly Projects Chart
        const monthlyCtx = document.getElementById('monthlyChart').getContext('2d');
        const monthlyData = <?php echo json_encode($monthly_data); ?>;
        
        new Chart(monthlyCtx, {
            type: 'bar',
            data: {
                labels: monthlyData.map(item => item.month),
                datasets: [{
                    label: 'New Projects',
                    data: monthlyData.map(item => item.projects),
                    backgroundColor: '#007bff',
                    borderRadius: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: { beginAtZero: true }
                },
                plugins: {
                    legend: { display: false }
                }
            }
        });
    </script>
</body>
</html>