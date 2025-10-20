<?php
session_start();

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    echo '<script>window.location.href = "index.php";</script>';
    exit();
}

require_once 'config/config.php';
require_once 'config/database.php';

$database = new Database();
$db = $database->getConnection();

// دالة مساعدة لحماية من قيم null
function safeNumber($value, $default = 0) {
    return $value !== null && is_numeric($value) ? (float)$value : (float)$default;
}

// جلب البيانات الحقيقية للتقارير
try {
    // المشاريع الشهرية
    $stmt = $db->query("SELECT 
        MONTHNAME(created_at) as month_name,
        MONTH(created_at) as month_num,
        COUNT(*) as count 
    FROM projects 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY MONTH(created_at), MONTHNAME(created_at)
    ORDER BY month_num");
    $monthlyProjects = $stmt->fetchAll();
    
    // حالة المشاريع
    $stmt = $db->query("SELECT 
        status, COUNT(*) as count 
    FROM projects 
    GROUP BY status");
    $projectStatus = $stmt->fetchAll();
    
    // أداء الأقسام
    $stmt = $db->query("SELECT 
        u.department,
        COUNT(DISTINCT p.id) as projects_count,
        AVG(COALESCE(p.progress, 0)) as avg_progress
    FROM users u
    LEFT JOIN projects p ON u.id = p.manager_id
    WHERE u.department IS NOT NULL AND u.department != ''
    GROUP BY u.department");
    $departmentPerformance = $stmt->fetchAll();
    
    // إحصائيات عامة مع حماية من null
    $stmt = $db->query("SELECT 
        (SELECT COUNT(*) FROM projects WHERE status = 'completed') as completed_projects,
        (SELECT AVG(COALESCE(DATEDIFF(COALESCE(end_date, NOW()), start_date), 0)) FROM projects WHERE status = 'completed') as avg_duration,
        (SELECT COUNT(*) FROM leads WHERE status = 'won') as won_leads,
        (SELECT SUM(COALESCE(budget, 0)) FROM projects WHERE status = 'completed') as total_revenue");
    $generalStats = $stmt->fetch();
    
} catch (Exception $e) {
    $monthlyProjects = [];
    $projectStatus = [];
    $departmentPerformance = [];
    $generalStats = [
        'completed_projects' => 0, 
        'avg_duration' => 0, 
        'won_leads' => 0, 
        'total_revenue' => 0
    ];
    error_log('Reports data error: ' . $e->getMessage());
}

// تحضير البيانات للرسوم البيانية مع حماية من null
$monthlyData = array_fill(0, 6, 0);
$monthLabels = [];
for ($i = 5; $i >= 0; $i--) {
    $date = new DateTime();
    $date->sub(new DateInterval("P{$i}M"));
    $monthLabels[] = $date->format('F');
    
    foreach ($monthlyProjects as $data) {
        if ($data['month_num'] == $date->format('n')) {
            $monthlyData[5-$i] = safeNumber($data['count']);
            break;
        }
    }
}

$statusLabels = [];
$statusData = [];
$statusColors = [
    'completed' => '#43A047',
    'active' => '#1976D2', 
    'planning' => '#FB8C00',
    'on_hold' => '#757575',
    'cancelled' => '#E53935'
];

foreach ($projectStatus as $status) {
    $label = [
        'completed' => 'مكتملة',
        'active' => 'نشطة',
        'planning' => 'تخطيط', 
        'on_hold' => 'متوقفة',
        'cancelled' => 'ملغية'
    ][$status['status']] ?? $status['status'];
    
    $statusLabels[] = $label;
    $statusData[] = safeNumber($status['count']);
}

$deptLabels = [];
$deptData = [];
foreach ($departmentPerformance as $dept) {
    if ($dept['department']) {
        $deptLabels[] = $dept['department'];
        $deptData[] = safeNumber($dept['avg_progress']);
    }
}

// تنظيف البيانات العامة من null
$generalStats = [
    'completed_projects' => safeNumber($generalStats['completed_projects']),
    'avg_duration' => safeNumber($generalStats['avg_duration']),
    'won_leads' => safeNumber($generalStats['won_leads']),
    'total_revenue' => safeNumber($generalStats['total_revenue'])
];
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>التقارير - Xfera Media</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js"></script>
</head>
<body>
    <div class="dashboard-container">
        <?php include 'includes/sidebar.php'; ?>

        <main class="main-content">
            <?php include 'includes/header.php'; ?>

            <div class="dashboard-content">
                <div class="page-header">
                    <h1>التقارير والإحصائيات</h1>
                    <div class="report-filters">
                        <select class="form-select" id="periodFilter" onchange="updateCharts()">
                            <option value="6">آخر 6 أشهر</option>
                            <option value="12">آخر سنة</option>
                            <option value="3">آخر 3 أشهر</option>
                        </select>
                        <button class="btn btn-primary" onclick="exportReport()">
                            <i class="fas fa-download"></i>
                            تصدير PDF
                        </button>
                    </div>
                </div>

                <div class="charts-container">
                    <!-- Monthly Projects Chart -->
                    <div class="chart-card">
                        <div class="chart-header">
                            <h3>المشاريع الشهرية</h3>
                            <div class="chart-actions">
                                <button class="btn-icon" onclick="refreshChart('monthlyChart')">
                                    <i class="fas fa-sync-alt"></i>
                                </button>
                            </div>
                        </div>
                        <div class="chart-body">
                            <canvas id="monthlyProjectsChart"></canvas>
                        </div>
                    </div>

                    <!-- Project Status Chart -->
                    <div class="chart-card">
                        <div class="chart-header">
                            <h3>حالة المشاريع</h3>
                            <div class="chart-actions">
                                <button class="btn-icon" onclick="refreshChart('statusChart')">
                                    <i class="fas fa-sync-alt"></i>
                                </button>
                            </div>
                        </div>
                        <div class="chart-body">
                            <canvas id="projectStatusChart"></canvas>
                        </div>
                    </div>

                    <!-- Department Performance Chart -->
                    <div class="chart-card">
                        <div class="chart-header">
                            <h3>أداء الأقسام</h3>
                            <div class="chart-actions">
                                <button class="btn-icon" onclick="refreshChart('deptChart')">
                                    <i class="fas fa-sync-alt"></i>
                                </button>
                            </div>
                        </div>
                        <div class="chart-body">
                            <canvas id="departmentChart"></canvas>
                        </div>
                    </div>

                    <!-- Statistics Summary -->
                    <div class="chart-card stats-card">
                        <div class="chart-header">
                            <h3>ملخص الإحصائيات</h3>
                        </div>
                        <div class="stats-grid">
                            <div class="stat-item">
                                <div class="stat-icon">
                                    <i class="fas fa-check-circle"></i>
                                </div>
                                <div class="stat-content">
                                    <span class="stat-number"><?php echo number_format($generalStats['completed_projects']); ?></span>
                                    <span class="stat-label">مشاريع مكتملة</span>
                                </div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-icon">
                                    <i class="fas fa-clock"></i>
                                </div>
                                <div class="stat-content">
                                    <span class="stat-number"><?php echo number_format($generalStats['avg_duration']); ?></span>
                                    <span class="stat-label">متوسط المدة (يوم)</span>
                                </div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-icon">
                                    <i class="fas fa-handshake"></i>
                                </div>
                                <div class="stat-content">
                                    <span class="stat-number"><?php echo number_format($generalStats['won_leads']); ?></span>
                                    <span class="stat-label">عملاء محولين</span>
                                </div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-icon">
                                    <i class="fas fa-dollar-sign"></i>
                                </div>
                                <div class="stat-content">
                                    <span class="stat-number"><?php echo number_format($generalStats['total_revenue']); ?></span>
                                    <span class="stat-label">إجمالي الإيرادات</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
        let monthlyChart, statusChart, deptChart;
        
        document.addEventListener('DOMContentLoaded', function() {
            initializeCharts();
        });

        function initializeCharts() {
            try {
                // Monthly Projects Chart
                const monthlyCtx = document.getElementById('monthlyProjectsChart');
                if (monthlyCtx) {
                    monthlyChart = new Chart(monthlyCtx, {
                        type: 'line',
                        data: {
                            labels: <?php echo json_encode($monthLabels); ?>,
                            datasets: [{
                                label: 'عدد المشاريع',
                                data: <?php echo json_encode($monthlyData); ?>,
                                borderColor: '#E53935',
                                backgroundColor: 'rgba(229, 57, 53, 0.1)',
                                tension: 0.4,
                                fill: true,
                                pointBackgroundColor: '#E53935',
                                pointBorderColor: '#fff',
                                pointBorderWidth: 2,
                                pointRadius: 6
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: {
                                    display: false
                                }
                            },
                            scales: {
                                y: {
                                    beginAtZero: true,
                                    ticks: {
                                        font: { family: 'Cairo' },
                                        stepSize: 1
                                    }
                                },
                                x: {
                                    ticks: {
                                        font: { family: 'Cairo' }
                                    }
                                }
                            }
                        }
                    });
                }

                // Project Status Chart
                const statusCtx = document.getElementById('projectStatusChart');
                if (statusCtx && <?php echo count($statusData); ?> > 0) {
                    statusChart = new Chart(statusCtx, {
                        type: 'doughnut',
                        data: {
                            labels: <?php echo json_encode($statusLabels); ?>,
                            datasets: [{
                                data: <?php echo json_encode($statusData); ?>,
                                backgroundColor: <?php echo json_encode(array_values($statusColors)); ?>,
                                borderWidth: 0
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: {
                                    position: 'bottom',
                                    labels: {
                                        font: { family: 'Cairo' },
                                        padding: 15,
                                        usePointStyle: true
                                    }
                                }
                            }
                        }
                    });
                } else if (statusCtx) {
                    statusCtx.parentElement.innerHTML = '<p style="text-align: center; color: #666; padding: 40px;">لا توجد بيانات لعرضها</p>';
                }

                // Department Performance Chart
                const deptCtx = document.getElementById('departmentChart');
                if (deptCtx && <?php echo count($deptData); ?> > 0) {
                    deptChart = new Chart(deptCtx, {
                        type: 'bar',
                        data: {
                            labels: <?php echo json_encode($deptLabels); ?>,
                            datasets: [{
                                label: 'الأداء %',
                                data: <?php echo json_encode($deptData); ?>,
                                backgroundColor: [
                                    'rgba(25, 118, 210, 0.8)',
                                    'rgba(67, 160, 71, 0.8)',
                                    'rgba(251, 140, 0, 0.8)',
                                    'rgba(156, 39, 176, 0.8)'
                                ],
                                borderColor: [
                                    '#1976D2',
                                    '#43A047',
                                    '#FB8C00',
                                    '#9C27B0'
                                ],
                                borderWidth: 2,
                                borderRadius: 6
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: {
                                    display: false
                                }
                            },
                            scales: {
                                y: {
                                    beginAtZero: true,
                                    max: 100,
                                    ticks: {
                                        font: { family: 'Cairo' },
                                        callback: function(value) {
                                            return value + '%';
                                        }
                                    }
                                },
                                x: {
                                    ticks: {
                                        font: { family: 'Cairo' }
                                    }
                                }
                            }
                        }
                    });
                } else if (deptCtx) {
                    deptCtx.parentElement.innerHTML = '<p style="text-align: center; color: #666; padding: 40px;">لا توجد بيانات أقسام</p>';
                }
                
            } catch (error) {
                console.error('خطأ في إنشاء الرسوم البيانية:', error);
                showChartError();
            }
        }

        function refreshChart(chartType) {
            location.reload();
        }

        function updateCharts() {
            const period = document.getElementById('periodFilter').value;
            window.location.href = window.location.pathname + '?period=' + period;
        }

        function exportReport() {
            window.print();
        }

        function showChartError() {
            const chartContainers = document.querySelectorAll('.chart-body');
            chartContainers.forEach(container => {
                container.innerHTML = `
                    <div style="display: flex; flex-direction: column; align-items: center; justify-content: center; height: 200px; color: #666;">
                        <i class="fas fa-exclamation-triangle" style="font-size: 2rem; margin-bottom: 10px; color: #ff9800;"></i>
                        <p>خطأ في تحميل الرسم البياني</p>
                    </div>
                `;
            });
        }
    </script>

    <style>
        .charts-container {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 25px;
        }

        .chart-card {
            background: var(--white);
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            overflow: hidden;
        }

        .chart-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px 25px;
            border-bottom: 1px solid var(--gray-200);
            background: var(--gray-50);
        }

        .chart-header h3 {
            margin: 0;
            color: var(--gray-800);
            font-weight: 600;
        }

        .chart-actions {
            display: flex;
            gap: 10px;
        }

        .btn-icon {
            background: none;
            border: none;
            padding: 8px;
            border-radius: var(--border-radius);
            color: var(--gray-600);
            cursor: pointer;
            transition: var(--transition);
        }

        .btn-icon:hover {
            background: var(--gray-200);
            color: var(--primary-color);
        }

        .chart-body {
            padding: 25px;
            height: 300px;
            position: relative;
        }

        .chart-body canvas {
            max-height: 100% !important;
        }

        .stats-card {
            grid-column: 1 / -1;
        }

        .stats-card .chart-body {
            padding: 0;
            height: auto;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 0;
        }

        .stat-item {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 25px;
            border-right: 1px solid var(--gray-200);
            transition: var(--transition);
        }

        .stat-item:last-child {
            border-right: none;
        }

        .stat-item:hover {
            background: var(--gray-50);
        }

        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary-color), var(--primary-light));
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-size: 1.2rem;
        }

        .stat-content {
            display: flex;
            flex-direction: column;
        }

        .stat-number {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--gray-800);
            line-height: 1;
        }

        .stat-label {
            font-size: 12px;
            color: var(--gray-600);
            margin-top: 5px;
        }

        @media (max-width: 1200px) {
            .charts-container {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .stat-item {
                border-right: none;
                border-bottom: 1px solid var(--gray-200);
            }
            
            .stat-item:nth-child(2n) {
                border-right: 1px solid var(--gray-200);
            }
            
            .stat-item:last-child,
            .stat-item:nth-last-child(2) {
                border-bottom: none;
            }
        }

        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .stat-item {
                border-right: none;
                border-bottom: 1px solid var(--gray-200);
            }
            
            .stat-item:last-child {
                border-bottom: none;
            }
            
            .chart-body {
                padding: 15px;
                height: 250px;
            }
        }

        @media print {
            .chart-actions,
            .report-filters {
                display: none !important;
            }
            
            .charts-container {
                grid-template-columns: 1fr;
                gap: 20px;
            }
            
            .chart-body {
                height: 300px;
            }
        }
    </style>
</body>
</html>