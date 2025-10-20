<?php
session_start();

// التحقق من تسجيل الدخول
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: index.php');
    exit();
}

require_once 'config/config.php';
require_once 'config/database.php';
require_once 'classes/User.php';

// إنشاء اتصال قاعدة البيانات
$database = new Database();
$db = $database->getConnection();

// دالة حماية من null
function safeNumber($value, $default = 0) {
    return $value !== null && is_numeric($value) ? (float)$value : (float)$default;
}

// جلب الإحصائيات الحقيقية مع حماية من null
try {
    // إحصائيات المشاريع
    $stmt = $db->query("SELECT 
        COUNT(*) as total_projects,
        COUNT(CASE WHEN status = 'active' THEN 1 END) as active_projects,
        COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_projects,
        COUNT(CASE WHEN status = 'planning' THEN 1 END) as planning_projects,
        AVG(COALESCE(progress, 0)) as avg_progress
    FROM projects");
    $projectStats = $stmt->fetch();
    
    // إحصائيات المهام
    $stmt = $db->query("SELECT 
        COUNT(*) as total_tasks,
        COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_tasks,
        COUNT(CASE WHEN status = 'in_progress' THEN 1 END) as in_progress_tasks,
        COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_tasks
    FROM tasks");
    $taskStats = $stmt->fetch();
    
    // إحصائيات الموظفين
    $stmt = $db->query("SELECT 
        COUNT(*) as total_employees,
        COUNT(CASE WHEN status = 'active' THEN 1 END) as active_employees,
        COUNT(CASE WHEN last_login >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END) as recent_logins
    FROM users WHERE role != 'super_admin'");
    $employeeStats = $stmt->fetch();
    
    // إحصائيات العملاء المحتملين (Leads)
    $stmt = $db->query("SELECT 
        COUNT(*) as total_leads,
        COUNT(CASE WHEN status = 'new' THEN 1 END) as new_leads,
        COUNT(CASE WHEN status = 'won' THEN 1 END) as won_leads,
        SUM(COALESCE(estimated_value, 0)) as total_value
    FROM leads");
    $leadStats = $stmt->fetch();
    
    // الأنشطة الأخيرة
    $stmt = $db->query("SELECT 
        al.action, al.description, al.created_at, u.name as user_name
    FROM audit_logs al 
    LEFT JOIN users u ON al.user_id = u.id 
    ORDER BY al.created_at DESC 
    LIMIT 5");
    $recentActivities = $stmt->fetchAll();
    
    // بيانات الرسوم البيانية
    $stmt = $db->query("SELECT 
        status,
        COUNT(*) as count 
    FROM projects 
    GROUP BY status");
    $projectStatusData = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    
    // مشاريع شهرية
    $stmt = $db->query("SELECT 
        MONTH(created_at) as month,
        COUNT(*) as count 
    FROM projects 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY MONTH(created_at)
    ORDER BY month");
    $monthlyProjects = $stmt->fetchAll();
    
} catch (Exception $e) {
    // قيم افتراضية في حالة الخطأ مع حماية من null
    $projectStats = [
        'total_projects' => 0, 
        'active_projects' => 0, 
        'completed_projects' => 0, 
        'planning_projects' => 0, 
        'avg_progress' => 0
    ];
    $taskStats = [
        'total_tasks' => 0, 
        'pending_tasks' => 0, 
        'in_progress_tasks' => 0, 
        'completed_tasks' => 0
    ];
    $employeeStats = [
        'total_employees' => 0, 
        'active_employees' => 0, 
        'recent_logins' => 0
    ];
    $leadStats = [
        'total_leads' => 0, 
        'new_leads' => 0, 
        'won_leads' => 0, 
        'total_value' => 0
    ];
    $recentActivities = [];
    $projectStatusData = [];
    $monthlyProjects = [];
    error_log('Dashboard data error: ' . $e->getMessage());
}

// تنظيف جميع الإحصائيات من null
$projectStats = [
    'total_projects' => safeNumber($projectStats['total_projects']),
    'active_projects' => safeNumber($projectStats['active_projects']),
    'completed_projects' => safeNumber($projectStats['completed_projects']),
    'planning_projects' => safeNumber($projectStats['planning_projects']),
    'avg_progress' => safeNumber($projectStats['avg_progress'])
];

$taskStats = [
    'total_tasks' => safeNumber($taskStats['total_tasks']),
    'pending_tasks' => safeNumber($taskStats['pending_tasks']),
    'in_progress_tasks' => safeNumber($taskStats['in_progress_tasks']),
    'completed_tasks' => safeNumber($taskStats['completed_tasks'])
];

$employeeStats = [
    'total_employees' => safeNumber($employeeStats['total_employees']),
    'active_employees' => safeNumber($employeeStats['active_employees']),
    'recent_logins' => safeNumber($employeeStats['recent_logins'])
];

$leadStats = [
    'total_leads' => safeNumber($leadStats['total_leads']),
    'new_leads' => safeNumber($leadStats['new_leads']),
    'won_leads' => safeNumber($leadStats['won_leads']),
    'total_value' => safeNumber($leadStats['total_value'])
];

// إعداد بيانات الرسم البياني مع حماية من null
$chartData = [
    'completed' => safeNumber($projectStatusData['completed'] ?? 0),
    'active' => safeNumber($projectStatusData['active'] ?? 0),
    'planning' => safeNumber($projectStatusData['planning'] ?? 0),
    'on_hold' => safeNumber($projectStatusData['on_hold'] ?? 0)
];

$monthlyData = [];
for ($i = 6; $i >= 1; $i--) {
    $month = date('n', strtotime("-{$i} months"));
    $monthlyData[] = 0;
    foreach ($monthlyProjects as $data) {
        if ($data['month'] == $month) {
            $monthlyData[count($monthlyData) - 1] = safeNumber($data['count']);
            break;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>لوحة التحكم - Xfera Media</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <div class="dashboard-container">
        <?php include 'includes/sidebar.php'; ?>

        <main class="main-content">
            <?php include 'includes/header.php'; ?>

            <div class="dashboard-content">
                <!-- Stats Cards -->
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-project-diagram"></i>
                        </div>
                        <div class="stat-info">
                            <h3 class="stat-number"><?php echo number_format($projectStats['total_projects']); ?></h3>
                            <p class="stat-label">إجمالي المشاريع</p>
                            <span class="stat-change positive">
                                <?php echo number_format($projectStats['active_projects']); ?> نشط
                            </span>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-tasks"></i>
                        </div>
                        <div class="stat-info">
                            <h3 class="stat-number"><?php echo number_format($taskStats['total_tasks']); ?></h3>
                            <p class="stat-label">إجمالي المهام</p>
                            <span class="stat-change <?php echo $taskStats['pending_tasks'] > 0 ? 'negative' : 'positive'; ?>">
                                <?php echo number_format($taskStats['pending_tasks']); ?> معلقة
                            </span>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="stat-info">
                            <h3 class="stat-number"><?php echo number_format($employeeStats['total_employees']); ?></h3>
                            <p class="stat-label">الموظفين</p>
                            <span class="stat-change positive">
                                <?php echo number_format($employeeStats['active_employees']); ?> نشط
                            </span>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-handshake"></i>
                        </div>
                        <div class="stat-info">
                            <h3 class="stat-number"><?php echo number_format($leadStats['total_leads']); ?></h3>
                            <p class="stat-label">العملاء المحتملين</p>
                            <span class="stat-change positive">
                                <?php echo number_format($leadStats['total_value']); ?> ريال
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Charts and Activities -->
                <div class="dashboard-grid">
                    <div class="chart-container">
                        <h3>إحصائيات المشاريع</h3>
                        <div class="chart-wrapper">
                            <canvas id="projectsChart" width="400" height="200"></canvas>
                        </div>
                    </div>
                    
                    <div class="activities-container">
                        <h3>الأنشطة الأخيرة</h3>
                        <div class="activity-list">
                            <?php if (empty($recentActivities)): ?>
                                <div class="no-activities">
                                    <i class="fas fa-history"></i>
                                    <p>لا توجد أنشطة حديثة</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($recentActivities as $activity): ?>
                                    <div class="activity-item">
                                        <div class="activity-icon">
                                            <i class="fas fa-<?php 
                                                echo $activity['action'] == 'user_login' ? 'sign-in-alt' : 
                                                    ($activity['action'] == 'project_created' ? 'plus' : 
                                                    ($activity['action'] == 'task_completed' ? 'check' : 'edit')); 
                                            ?>"></i>
                                        </div>
                                        <div class="activity-content">
                                            <p><?php echo htmlspecialchars($activity['description']); ?></p>
                                            <span class="activity-time">
                                                <?php 
                                                $time = new DateTime($activity['created_at']);
                                                $now = new DateTime();
                                                $diff = $now->diff($time);
                                                
                                                if ($diff->days > 0) {
                                                    echo $diff->days . ' يوم';
                                                } elseif ($diff->h > 0) {
                                                    echo $diff->h . ' ساعة';
                                                } else {
                                                    echo $diff->i . ' دقيقة';
                                                }
                                                echo ' - بواسطة ' . htmlspecialchars($activity['user_name'] ?? 'النظام');
                                                ?>
                                            </span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Additional Statistics -->
                <div class="additional-stats">
                    <div class="stat-row">
                        <div class="mini-stat">
                            <i class="fas fa-clock"></i>
                            <div>
                                <span><?php echo number_format($taskStats['in_progress_tasks']); ?></span>
                                <p>مهام قيد التنفيذ</p>
                            </div>
                        </div>
                        <div class="mini-stat">
                            <i class="fas fa-check-circle"></i>
                            <div>
                                <span><?php echo number_format($taskStats['completed_tasks']); ?></span>
                                <p>مهام مكتملة</p>
                            </div>
                        </div>
                        <div class="mini-stat">
                            <i class="fas fa-chart-line"></i>
                            <div>
                                <span><?php echo number_format($projectStats['avg_progress'], 1); ?>%</span>
                                <p>متوسط التقدم</p>
                            </div>
                        </div>
                        <div class="mini-stat">
                            <i class="fas fa-user-clock"></i>
                            <div>
                                <span><?php echo number_format($employeeStats['recent_logins']); ?></span>
                                <p>دخول الأسبوع</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
        // تهيئة الرسم البياني بالبيانات الحقيقية
        document.addEventListener('DOMContentLoaded', function() {
            const projectsCtx = document.getElementById('projectsChart');
            
            if (projectsCtx && typeof Chart !== 'undefined') {
                try {
                    new Chart(projectsCtx, {
                        type: 'doughnut',
                        data: {
                            labels: ['مكتملة', 'نشطة', 'تخطيط', 'متوقفة'],
                            datasets: [{
                                data: [
                                    <?php echo $chartData['completed']; ?>,
                                    <?php echo $chartData['active']; ?>,
                                    <?php echo $chartData['planning']; ?>,
                                    <?php echo $chartData['on_hold']; ?>
                                ],
                                backgroundColor: ['#43A047', '#1976D2', '#FB8C00', '#757575'],
                                borderWidth: 0,
                                hoverBorderWidth: 3,
                                hoverBorderColor: '#fff'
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
                } catch (error) {
                    console.error('خطأ في إنشاء الرسم البياني:', error);
                    projectsCtx.parentElement.innerHTML = '<p style="text-align: center; color: #666; padding: 40px;">خطأ في تحميل الرسم البياني</p>';
                }
            }
        });

        // تحديث البيانات كل دقيقة
        setInterval(function() {
            location.reload();
        }, 60000);
    </script>

    <style>
        .chart-wrapper {
            position: relative;
            height: 300px;
            width: 100%;
        }
        
        .additional-stats {
            margin-top: 30px;
            background: var(--white);
            border-radius: var(--border-radius);
            padding: 25px;
            box-shadow: var(--shadow);
        }
        
        .stat-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
        }
        
        .mini-stat {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 15px;
            border-radius: var(--border-radius);
            background: var(--gray-50);
            transition: var(--transition);
        }
        
        .mini-stat:hover {
            background: var(--gray-100);
            transform: translateY(-2px);
        }
        
        .mini-stat i {
            font-size: 1.5rem;
            color: var(--primary-color);
            width: 30px;
            text-align: center;
        }
        
        .mini-stat span {
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--gray-800);
            display: block;
        }
        
        .mini-stat p {
            font-size: 12px;
            color: var(--gray-600);
            margin: 0;
        }
        
        .no-activities {
            text-align: center;
            padding: 40px 20px;
            color: var(--gray-500);
        }
        
        .no-activities i {
            font-size: 2rem;
            margin-bottom: 10px;
            opacity: 0.5;
        }
        
        @media (max-width: 768px) {
            .dashboard-grid {
                grid-template-columns: 1fr;
            }
            
            .stat-row {
                grid-template-columns: repeat(2, 1fr);
            }
        }
    </style>
</body>
</html>