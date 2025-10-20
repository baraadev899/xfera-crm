<?php
session_start();

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    echo '<script>window.location.href = "index.php";</script>';
    exit();
}

// فحص الصلاحيات - المدير العام والمدير فقط
if (!in_array($_SESSION['user_role'], ['super_admin', 'admin'])) {
    echo '<script>window.location.href = "dashboard.php?error=access_denied";</script>';
    exit();
}

require_once 'config/config.php';
require_once 'config/database.php';
require_once 'classes/User.php';

$database = new Database();
$db = $database->getConnection();

// دالة حماية من null
function safeString($value) {
    return $value !== null ? htmlspecialchars($value) : 'غير محدد';
}

// معالجة الفلاتر
$whereClause = "WHERE 1=1";
$params = [];

// فلتر بالمستخدم
if (!empty($_GET['user_id'])) {
    $whereClause .= " AND al.user_id = ?";
    $params[] = $_GET['user_id'];
}

// فلتر بنوع العملية
if (!empty($_GET['action'])) {
    $whereClause .= " AND al.action = ?";
    $params[] = $_GET['action'];
}

// فلتر بالتاريخ من
if (!empty($_GET['date_from'])) {
    $whereClause .= " AND DATE(al.created_at) >= ?";
    $params[] = $_GET['date_from'];
}

// فلتر بالتاريخ إلى
if (!empty($_GET['date_to'])) {
    $whereClause .= " AND DATE(al.created_at) <= ?";
    $params[] = $_GET['date_to'];
}

// فلتر بعنوان IP
if (!empty($_GET['ip_address'])) {
    $whereClause .= " AND al.ip_address LIKE ?";
    $params[] = '%' . $_GET['ip_address'] . '%';
}

// البحث في الوصف
if (!empty($_GET['search'])) {
    $whereClause .= " AND al.description LIKE ?";
    $params[] = '%' . $_GET['search'] . '%';
}

// إعدادات الصفحات
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
$offset = ($page - 1) * $limit;

try {
    // جلب إجمالي عدد السجلات
    $countQuery = "SELECT COUNT(*) FROM audit_logs al LEFT JOIN users u ON al.user_id = u.id $whereClause";
    $countStmt = $db->prepare($countQuery);
    $countStmt->execute($params);
    $totalRecords = $countStmt->fetchColumn();
    $totalPages = ceil($totalRecords / $limit);

    // جلب السجلات مع الفلاتر
    $query = "
        SELECT 
            al.*,
            u.name as user_name,
            u.email as user_email,
            u.role as user_role
        FROM audit_logs al 
        LEFT JOIN users u ON al.user_id = u.id 
        $whereClause
        ORDER BY al.created_at DESC 
        LIMIT ? OFFSET ?
    ";
    
   // بدلاً من إضافتهم لـ $params
$query = "
    SELECT 
        al.*,
        u.name as user_name,
        u.email as user_email,
        u.role as user_role
    FROM audit_logs al 
    LEFT JOIN users u ON al.user_id = u.id 
    $whereClause
    ORDER BY al.created_at DESC 
    LIMIT $limit OFFSET $offset
";

// وتنفيذ الاستعلام بـ $params الأصلي بس
$stmt = $db->prepare($query);
$stmt->execute($params);

    
    $stmt = $db->prepare($query);
    $stmt->execute($params);
    $logs = $stmt->fetchAll();

    // جلب قائمة المستخدمين للفلتر
    $usersStmt = $db->query("SELECT id, name FROM users ORDER BY name");
    $users = $usersStmt->fetchAll();

    // جلب أنواع العمليات المختلفة
    $actionsStmt = $db->query("SELECT DISTINCT action FROM audit_logs ORDER BY action");
    $actions = $actionsStmt->fetchAll();

    // إحصائيات سريعة
    $statsStmt = $db->query("
        SELECT 
            COUNT(*) as total_logs,
            COUNT(CASE WHEN created_at >= CURDATE() THEN 1 END) as today_logs,
            COUNT(CASE WHEN created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) THEN 1 END) as week_logs,
            COUNT(DISTINCT user_id) as active_users,
            COUNT(DISTINCT ip_address) as unique_ips
        FROM audit_logs
    ");
    $stats = $statsStmt->fetch();

} catch (Exception $e) {
    $logs = [];
    $users = [];
    $actions = [];
    $stats = ['total_logs' => 0, 'today_logs' => 0, 'week_logs' => 0, 'active_users' => 0, 'unique_ips' => 0];
    $totalRecords = 0;
    $totalPages = 0;
    $error = 'خطأ في جلب البيانات: ' . $e->getMessage();
}

// تحديد أسماء العمليات بالعربية
$actionNames = [
    'user_login' => 'تسجيل دخول',
    'user_logout' => 'تسجيل خروج',
    'user_created' => 'إنشاء مستخدم',
    'user_updated' => 'تحديث مستخدم',
    'user_deleted' => 'حذف مستخدم',
    'password_changed' => 'تغيير كلمة المرور',
    'project_created' => 'إنشاء مشروع',
    'project_updated' => 'تحديث مشروع',
    'project_deleted' => 'حذف مشروع',
    'task_created' => 'إنشاء مهمة',
    'task_updated' => 'تحديث مهمة',
    'task_deleted' => 'حذف مهمة',
    'task_completed' => 'إنجاز مهمة',
    'lead_created' => 'إضافة عميل محتمل',
    'lead_updated' => 'تحديث عميل محتمل',
    'lead_deleted' => 'حذف عميل محتمل',
    'payroll_created' => 'إنشاء راتب',
    'payroll_updated' => 'تحديث راتب',
    'settings_updated' => 'تحديث إعدادات',
    'backup_created' => 'إنشاء نسخة احتياطية',
    'logs_cleared' => 'تنظيف السجلات',
    'maintenance_toggled' => 'تغيير وضع الصيانة'
];

// أيقونات العمليات
$actionIcons = [
    'user_login' => 'fa-sign-in-alt',
    'user_logout' => 'fa-sign-out-alt',
    'user_created' => 'fa-user-plus',
    'user_updated' => 'fa-user-edit',
    'user_deleted' => 'fa-user-times',
    'password_changed' => 'fa-key',
    'project_created' => 'fa-plus-circle',
    'project_updated' => 'fa-edit',
    'project_deleted' => 'fa-trash',
    'task_created' => 'fa-plus-square',
    'task_updated' => 'fa-edit',
    'task_deleted' => 'fa-trash-alt',
    'task_completed' => 'fa-check-circle',
    'lead_created' => 'fa-handshake',
    'lead_updated' => 'fa-edit',
    'lead_deleted' => 'fa-times-circle',
    'payroll_created' => 'fa-money-bill-wave',
    'payroll_updated' => 'fa-money-check-alt',
    'settings_updated' => 'fa-cogs',
    'backup_created' => 'fa-download',
    'logs_cleared' => 'fa-broom',
    'maintenance_toggled' => 'fa-tools'
];

// ألوان العمليات
$actionColors = [
    'user_login' => 'success',
    'user_logout' => 'info',
    'user_created' => 'success',
    'user_updated' => 'warning',
    'user_deleted' => 'danger',
    'password_changed' => 'warning',
    'project_created' => 'success',
    'project_updated' => 'warning',
    'project_deleted' => 'danger',
    'task_created' => 'success',
    'task_updated' => 'warning',
    'task_deleted' => 'danger',
    'task_completed' => 'success',
    'lead_created' => 'success',
    'lead_updated' => 'warning',
    'lead_deleted' => 'danger',
    'payroll_created' => 'success',
    'payroll_updated' => 'warning',
    'settings_updated' => 'info',
    'backup_created' => 'info',
    'logs_cleared' => 'warning',
    'maintenance_toggled' => 'warning'
];
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>سجل العمليات - Xfera Media</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="dashboard-container">
        <?php include 'includes/sidebar.php'; ?>

        <main class="main-content">
            <?php include 'includes/header.php'; ?>

            <div class="dashboard-content">
                <?php if (isset($error)): ?>
                    <div class="alert alert-error">
                        <i class="fas fa-exclamation-triangle"></i>
                        <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>

                <div class="page-header">
                    <h1><i class="fas fa-history"></i> سجل العمليات</h1>
                    <div class="header-actions">
                        <div class="logs-info">
                            <span class="info-badge">
                                <i class="fas fa-list"></i>
                                <?php echo number_format($totalRecords); ?> سجل
                            </span>
                        </div>
                        <button class="btn btn-secondary" onclick="exportLogs()">
                            <i class="fas fa-download"></i>
                            تصدير
                        </button>
                    </div>
                </div>

                <!-- إحصائيات سريعة -->
                <div class="logs-stats">
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-list-ol"></i>
                        </div>
                        <div class="stat-info">
                            <h3><?php echo number_format($stats['total_logs']); ?></h3>
                            <p>إجمالي السجلات</p>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-calendar-day"></i>
                        </div>
                        <div class="stat-info">
                            <h3><?php echo number_format($stats['today_logs']); ?></h3>
                            <p>سجلات اليوم</p>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-calendar-week"></i>
                        </div>
                        <div class="stat-info">
                            <h3><?php echo number_format($stats['week_logs']); ?></h3>
                            <p>سجلات الأسبوع</p>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="stat-info">
                            <h3><?php echo number_format($stats['active_users']); ?></h3>
                            <p>مستخدمين نشطين</p>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-globe"></i>
                        </div>
                        <div class="stat-info">
                            <h3><?php echo number_format($stats['unique_ips']); ?></h3>
                            <p>عناوين IP مختلفة</p>
                        </div>
                    </div>
                </div>

                <!-- فلاتر البحث -->
                <div class="filters-container">
                    <form method="GET" class="filters-form">
                        <div class="filters-row">
                            <div class="filter-group">
                                <label for="user_id">المستخدم</label>
                                <select id="user_id" name="user_id">
                                    <option value="">جميع المستخدمين</option>
                                    <?php foreach ($users as $user): ?>
                                        <option value="<?php echo $user['id']; ?>" 
                                                <?php echo ($_GET['user_id'] ?? '') == $user['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($user['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="filter-group">
                                <label for="action">نوع العملية</label>
                                <select id="action" name="action">
                                    <option value="">جميع العمليات</option>
                                    <?php foreach ($actions as $action): ?>
                                        <option value="<?php echo $action['action']; ?>" 
                                                <?php echo ($_GET['action'] ?? '') == $action['action'] ? 'selected' : ''; ?>>
                                            <?php echo $actionNames[$action['action']] ?? $action['action']; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="filter-group">
                                <label for="date_from">من تاريخ</label>
                                <input type="date" id="date_from" name="date_from" 
                                       value="<?php echo htmlspecialchars($_GET['date_from'] ?? ''); ?>">
                            </div>
                            
                            <div class="filter-group">
                                <label for="date_to">إلى تاريخ</label>
                                <input type="date" id="date_to" name="date_to" 
                                       value="<?php echo htmlspecialchars($_GET['date_to'] ?? ''); ?>">
                            </div>
                        </div>
                        
                        <div class="filters-row">
                            <div class="filter-group">
                                <label for="ip_address">عنوان IP</label>
                                <input type="text" id="ip_address" name="ip_address" 
                                       placeholder="192.168.1.1" 
                                       value="<?php echo htmlspecialchars($_GET['ip_address'] ?? ''); ?>">
                            </div>
                            
                            <div class="filter-group">
                                <label for="search">البحث في الوصف</label>
                                <input type="text" id="search" name="search" 
                                       placeholder="ابحث في وصف العملية..." 
                                       value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>">
                            </div>
                            
                            <div class="filter-group">
                                <label for="limit">عدد السجلات</label>
                                <select id="limit" name="limit">
                                    <option value="25" <?php echo ($_GET['limit'] ?? 50) == 25 ? 'selected' : ''; ?>>25</option>
                                    <option value="50" <?php echo ($_GET['limit'] ?? 50) == 50 ? 'selected' : ''; ?>>50</option>
                                    <option value="100" <?php echo ($_GET['limit'] ?? 50) == 100 ? 'selected' : ''; ?>>100</option>
                                    <option value="200" <?php echo ($_GET['limit'] ?? 50) == 200 ? 'selected' : ''; ?>>200</option>
                                </select>
                            </div>
                            
                            <div class="filter-actions">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-search"></i>
                                    بحث
                                </button>
                                <a href="audit-logs.php" class="btn btn-secondary">
                                    <i class="fas fa-times"></i>
                                    مسح الفلاتر
                                </a>
                            </div>
                        </div>
                    </form>
                </div>

                <!-- جدول السجلات -->
                <div class="logs-table-container">
                    <?php if (empty($logs)): ?>
                        <div class="no-logs">
                            <i class="fas fa-history"></i>
                            <h3>لا توجد سجلات</h3>
                            <p>لا توجد سجلات تطابق معايير البحث المحددة</p>
                        </div>
                    <?php else: ?>
                        <table class="logs-table">
                            <thead>
                                <tr>
                                    <th>التوقيت</th>
                                    <th>المستخدم</th>
                                    <th>العملية</th>
                                    <th>الوصف</th>
                                    <th>عنوان IP</th>
                                    <th>المتصفح</th>
                                    <th>تفاصيل</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($logs as $log): ?>
                                    <tr class="log-row" data-action="<?php echo $log['action']; ?>">
                                        <td class="timestamp">
                                            <div class="time-info">
                                                <strong><?php echo date('Y/m/d', strtotime($log['created_at'])); ?></strong>
                                                <small><?php echo date('H:i:s', strtotime($log['created_at'])); ?></small>
                                            </div>
                                        </td>
                                        
                                        <td class="user-info">
                                            <?php if ($log['user_name']): ?>
                                                <div class="user-details">
                                                    <strong><?php echo safeString($log['user_name']); ?></strong>
                                                    <small><?php echo safeString($log['user_email']); ?></small>
                                                    <span class="user-role role-<?php echo $log['user_role']; ?>">
                                                        <?php 
                                                        $roleNames = [
                                                            'super_admin' => 'مدير عام',
                                                            'admin' => 'مدير',
                                                            'hr' => 'موارد بشرية',
                                                            'sales' => 'مبيعات',
                                                            'employee' => 'موظف'
                                                        ];
                                                        echo $roleNames[$log['user_role']] ?? $log['user_role']; 
                                                        ?>
                                                    </span>
                                                </div>
                                            <?php else: ?>
                                                <span class="system-user">النظام</span>
                                            <?php endif; ?>
                                        </td>
                                        
                                        <td class="action-info">
                                            <div class="action-badge action-<?php echo $actionColors[$log['action']] ?? 'info'; ?>">
                                                <i class="fas <?php echo $actionIcons[$log['action']] ?? 'fa-info-circle'; ?>"></i>
                                                <span><?php echo $actionNames[$log['action']] ?? $log['action']; ?></span>
                                            </div>
                                        </td>
                                        
                                        <td class="description">
                                            <p><?php echo safeString($log['description']); ?></p>
                                            <?php if ($log['table_name']): ?>
                                                <small class="table-info">
                                                    <i class="fas fa-table"></i>
                                                    جدول: <?php echo safeString($log['table_name']); ?>
                                                    <?php if ($log['record_id']): ?>
                                                        | معرف: <?php echo $log['record_id']; ?>
                                                    <?php endif; ?>
                                                </small>
                                            <?php endif; ?>
                                        </td>
                                        
                                        <td class="ip-address">
                                            <code><?php echo safeString($log['ip_address']); ?></code>
                                        </td>
                                        
                                        <td class="user-agent">
                                            <div class="browser-info">
                                                <?php 
                                                $userAgent = $log['user_agent'] ?? '';
                                                if (strpos($userAgent, 'Chrome') !== false) {
                                                    echo '<i class="fab fa-chrome"></i>';
                                                } elseif (strpos($userAgent, 'Firefox') !== false) {
                                                    echo '<i class="fab fa-firefox"></i>';
                                                } elseif (strpos($userAgent, 'Safari') !== false) {
                                                    echo '<i class="fab fa-safari"></i>';
                                                } elseif (strpos($userAgent, 'Edge') !== false) {
                                                    echo '<i class="fab fa-edge"></i>';
                                                } else {
                                                    echo '<i class="fas fa-globe"></i>';
                                                }
                                                ?>
                                                <small title="<?php echo safeString($userAgent); ?>">
                                                    <?php echo substr(safeString($userAgent), 0, 30) . (strlen($userAgent) > 30 ? '...' : ''); ?>
                                                </small>
                                            </div>
                                        </td>
                                        
                                        <td class="actions">
                                            <button class="btn btn-secondary btn-sm" onclick="viewLogDetails(<?php echo $log['id']; ?>)" title="عرض التفاصيل">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>

                        <!-- صفحات التنقل -->
                        <?php if ($totalPages > 1): ?>
                            <div class="pagination-container">
                                <div class="pagination-info">
                                    عرض <?php echo ($offset + 1); ?> - <?php echo min($offset + $limit, $totalRecords); ?> 
                                    من <?php echo number_format($totalRecords); ?> سجل
                                </div>
                                
                                <div class="pagination">
                                    <?php if ($page > 1): ?>
                                        <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => 1])); ?>" class="page-link">
                                            <i class="fas fa-angle-double-right"></i>
                                        </a>
                                        <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>" class="page-link">
                                            <i class="fas fa-angle-right"></i>
                                        </a>
                                    <?php endif; ?>
                                    
                                    <?php
                                    $start = max(1, $page - 2);
                                    $end = min($totalPages, $page + 2);
                                    
                                    for ($i = $start; $i <= $end; $i++):
                                    ?>
                                        <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>" 
                                           class="page-link <?php echo $i == $page ? 'active' : ''; ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    <?php endfor; ?>
                                    
                                    <?php if ($page < $totalPages): ?>
                                        <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>" class="page-link">
                                            <i class="fas fa-angle-left"></i>
                                        </a>
                                        <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $totalPages])); ?>" class="page-link">
                                            <i class="fas fa-angle-double-left"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>

    <!-- Modal لعرض تفاصيل السجل -->
    <div id="logDetailsModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('logDetailsModal')">&times;</span>
            <h2><i class="fas fa-info-circle"></i> تفاصيل السجل</h2>
            <div id="logDetailsContent">
                <!-- سيتم ملء المحتوى عبر JavaScript -->
            </div>
        </div>
    </div>

    <script src="assets/js/dashboard.js"></script>
    <script>
        // عرض تفاصيل السجل
        function viewLogDetails(logId) {
            fetch(`get-log-details.php?id=${logId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        const log = data.log;
                        const content = `
                            <div class="log-details">
                                <div class="detail-section">
                                    <h4>معلومات أساسية</h4>
                                    <div class="detail-grid">
                                        <div class="detail-item">
                                            <label>التوقيت:</label>
                                            <span>${log.created_at}</span>
                                        </div>
                                        <div class="detail-item">
                                            <label>المستخدم:</label>
                                            <span>${log.user_name || 'النظام'}</span>
                                        </div>
                                        <div class="detail-item">
                                            <label>العملية:</label>
                                            <span>${log.action}</span>
                                        </div>
                                        <div class="detail-item">
                                            <label>عنوان IP:</label>
                                            <span>${log.ip_address}</span>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="detail-section">
                                    <h4>الوصف</h4>
                                    <p>${log.description}</p>
                                </div>
                                
                                ${log.user_agent ? `
                                <div class="detail-section">
                                    <h4>معلومات المتصفح</h4>
                                    <p class="user-agent">${log.user_agent}</p>
                                </div>
                                ` : ''}
                                
                                ${log.old_values || log.new_values ? `
                                <div class="detail-section">
                                    <h4>التغييرات</h4>
                                    ${log.old_values ? `
                                        <div class="values-section">
                                            <h5>القيم القديمة:</h5>
                                            <pre class="json-display">${JSON.stringify(JSON.parse(log.old_values), null, 2)}</pre>
                                        </div>
                                    ` : ''}
                                    ${log.new_values ? `
                                        <div class="values-section">
                                            <h5>القيم الجديدة:</h5>
                                            <pre class="json-display">${JSON.stringify(JSON.parse(log.new_values), null, 2)}</pre>
                                        </div>
                                    ` : ''}
                                </div>
                                ` : ''}
                                
                                ${log.metadata ? `
                                <div class="detail-section">
                                    <h4>بيانات إضافية</h4>
                                    <pre class="json-display">${JSON.stringify(JSON.parse(log.metadata), null, 2)}</pre>
                                </div>
                                ` : ''}
                            </div>
                        `;
                        
                        document.getElementById('logDetailsContent').innerHTML = content;
                        openModal('logDetailsModal');
                    } else {
                        alert('خطأ في جلب تفاصيل السجل');
                    }
                })
                .catch(error => {
                   console.error('Error:', error);
                   alert('حدث خطأ في جلب تفاصيل السجل');
               });
       }
       
       // تصدير السجلات
       function exportLogs() {
           const params = new URLSearchParams(window.location.search);
           params.set('export', 'csv');
           window.open(`export-logs.php?${params.toString()}`, '_blank');
       }
       
       // تطبيق الفلاتر تلقائياً عند التغيير
       document.addEventListener('DOMContentLoaded', function() {
           const filterInputs = document.querySelectorAll('.filters-form select, .filters-form input');
           filterInputs.forEach(input => {
               if (input.type !== 'submit') {
                   input.addEventListener('change', function() {
                       // تأخير التطبيق للسماح بكتابة النص
                       if (this.type === 'text' || this.type === 'search') {
                           clearTimeout(this.searchTimeout);
                           this.searchTimeout = setTimeout(() => {
                               this.form.submit();
                           }, 1000);
                       } else {
                           this.form.submit();
                       }
                   });
               }
           });
           
           // منع إرسال النموذج عند الضغط على Enter في حقول النص
           document.querySelectorAll('.filters-form input[type="text"]').forEach(input => {
               input.addEventListener('keypress', function(e) {
                   if (e.key === 'Enter') {
                       e.preventDefault();
                       this.form.submit();
                   }
               });
           });
       });
       
       // تلوين الصفوف حسب نوع العملية
       document.querySelectorAll('.log-row').forEach(row => {
           const action = row.getAttribute('data-action');
           if (action.includes('delete') || action.includes('deleted')) {
               row.classList.add('danger-row');
           } else if (action.includes('create') || action.includes('created')) {
               row.classList.add('success-row');
           } else if (action.includes('update') || action.includes('updated')) {
               row.classList.add('warning-row');
           } else if (action.includes('login')) {
               row.classList.add('info-row');
           }
       });
       
       // إضافة مؤثرات بصرية للجدول
       document.querySelectorAll('.logs-table tbody tr').forEach((row, index) => {
           row.style.animationDelay = `${index * 0.05}s`;
           row.classList.add('fade-in-row');
       });
       
       // تحسين عرض تواريخ نسبية
       function updateRelativeTimes() {
           document.querySelectorAll('.timestamp').forEach(timeElement => {
               const timeInfo = timeElement.querySelector('.time-info');
               const dateText = timeInfo.querySelector('strong').textContent;
               const timeText = timeInfo.querySelector('small').textContent;
               
               const logDate = new Date(dateText + ' ' + timeText);
               const now = new Date();
               const diffMs = now - logDate;
               const diffHours = Math.floor(diffMs / (1000 * 60 * 60));
               const diffDays = Math.floor(diffHours / 24);
               
               let relativeTime = '';
               if (diffDays > 7) {
                   relativeTime = `${diffDays} يوم`;
               } else if (diffDays > 0) {
                   relativeTime = `${diffDays} يوم`;
               } else if (diffHours > 0) {
                   relativeTime = `${diffHours} ساعة`;
               } else {
                   relativeTime = 'الآن';
               }
               
               if (!timeInfo.querySelector('.relative-time')) {
                   const relativeSpan = document.createElement('span');
                   relativeSpan.className = 'relative-time';
                   relativeSpan.textContent = `(منذ ${relativeTime})`;
                   timeInfo.appendChild(relativeSpan);
               }
           });
       }
       
       // تحديث الأوقات النسبية كل دقيقة
       updateRelativeTimes();
       setInterval(updateRelativeTimes, 60000);
       
       // وظيفة البحث السريع
       function quickSearch(term) {
           const rows = document.querySelectorAll('.logs-table tbody tr');
           const searchTerm = term.toLowerCase();
           
           rows.forEach(row => {
               const text = row.textContent.toLowerCase();
               const shouldShow = text.includes(searchTerm);
               row.style.display = shouldShow ? '' : 'none';
           });
       }
       
       // إضافة اختصارات لوحة المفاتيح
       document.addEventListener('keydown', function(e) {
           // Ctrl + F للبحث
           if (e.ctrlKey && e.key === 'f') {
               e.preventDefault();
               document.getElementById('search').focus();
           }
           
           // Ctrl + E للتصدير
           if (e.ctrlKey && e.key === 'e') {
               e.preventDefault();
               exportLogs();
           }
           
           // Ctrl + R لمسح الفلاتر
           if (e.ctrlKey && e.key === 'r') {
               e.preventDefault();
               window.location.href = 'audit-logs.php';
           }
       });
       
       console.log('✅ Audit logs page loaded successfully');
   </script>
   
   <style>
       /* إضافات CSS خاصة بصفحة سجل العمليات */
       .logs-stats {
           display: grid;
           grid-template-columns: repeat(5, 1fr);
           gap: 20px;
           margin-bottom: 30px;
       }
       
       .filters-container {
           background: var(--white);
           border-radius: var(--border-radius);
           box-shadow: var(--shadow);
           padding: 25px;
           margin-bottom: 30px;
       }
       
       .filters-row {
           display: grid;
           grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
           gap: 20px;
           margin-bottom: 20px;
       }
       
       .filter-group {
           display: flex;
           flex-direction: column;
       }
       
       .filter-group label {
           margin-bottom: 8px;
           font-weight: 600;
           color: var(--gray-700);
           font-size: 14px;
       }
       
       .filter-group input,
       .filter-group select {
           padding: 10px 12px;
           border: 2px solid var(--gray-300);
           border-radius: var(--border-radius);
           font-size: 14px;
           transition: var(--transition);
       }
       
       .filter-group input:focus,
       .filter-group select:focus {
           outline: none;
           border-color: var(--primary-color);
           box-shadow: 0 0 0 3px rgba(229, 57, 53, 0.1);
       }
       
       .filter-actions {
           display: flex;
           gap: 10px;
           align-items: end;
           justify-content: center;
       }
       
       .logs-table-container {
           background: var(--white);
           border-radius: var(--border-radius);
           box-shadow: var(--shadow);
           overflow: hidden;
       }
       
       .logs-table {
           width: 100%;
           border-collapse: collapse;
       }
       
       .logs-table th,
       .logs-table td {
           padding: 12px;
           text-align: right;
           border-bottom: 1px solid var(--gray-200);
           vertical-align: top;
       }
       
       .logs-table th {
           background: var(--gray-100);
           font-weight: 600;
           color: var(--gray-700);
           position: sticky;
           top: 0;
           z-index: 10;
       }
       
       .timestamp {
           min-width: 120px;
       }
       
       .time-info {
           display: flex;
           flex-direction: column;
           gap: 2px;
       }
       
       .time-info strong {
           color: var(--gray-800);
           font-size: 13px;
       }
       
       .time-info small {
           color: var(--gray-500);
           font-size: 11px;
       }
       
       .relative-time {
           color: var(--primary-color);
           font-size: 10px;
           font-style: italic;
       }
       
       .user-details {
           display: flex;
           flex-direction: column;
           gap: 3px;
       }
       
       .user-details strong {
           color: var(--gray-800);
           font-size: 13px;
       }
       
       .user-details small {
           color: var(--gray-500);
           font-size: 11px;
       }
       
       .user-role {
           padding: 2px 6px;
           border-radius: 10px;
           font-size: 10px;
           font-weight: 600;
           text-transform: uppercase;
       }
       
       .system-user {
           color: var(--gray-500);
           font-style: italic;
           font-weight: 500;
       }
       
       .action-badge {
           display: inline-flex;
           align-items: center;
           gap: 6px;
           padding: 6px 10px;
           border-radius: 15px;
           font-size: 12px;
           font-weight: 600;
           text-transform: uppercase;
           letter-spacing: 0.5px;
       }
       
       .action-success {
           background: rgba(67, 160, 71, 0.1);
           color: var(--success-color);
           border: 1px solid rgba(67, 160, 71, 0.2);
       }
       
       .action-warning {
           background: rgba(251, 140, 0, 0.1);
           color: var(--warning-color);
           border: 1px solid rgba(251, 140, 0, 0.2);
       }
       
       .action-danger {
           background: rgba(229, 57, 53, 0.1);
           color: var(--danger-color);
           border: 1px solid rgba(229, 57, 53, 0.2);
       }
       
       .action-info {
           background: rgba(25, 118, 210, 0.1);
           color: var(--secondary-color);
           border: 1px solid rgba(25, 118, 210, 0.2);
       }
       
       .description p {
           margin: 0;
           color: var(--gray-800);
           font-size: 13px;
           line-height: 1.4;
       }
       
       .table-info {
           color: var(--gray-500);
           font-size: 11px;
           margin-top: 4px;
           display: flex;
           align-items: center;
           gap: 4px;
       }
       
       .ip-address code {
           background: var(--gray-100);
           padding: 4px 8px;
           border-radius: 4px;
           font-family: 'Courier New', monospace;
           font-size: 12px;
           color: var(--gray-700);
       }
       
       .browser-info {
           display: flex;
           align-items: center;
           gap: 6px;
       }
       
       .browser-info i {
           color: var(--gray-600);
           font-size: 14px;
       }
       
       .browser-info small {
           color: var(--gray-500);
           font-size: 11px;
           max-width: 150px;
           overflow: hidden;
           text-overflow: ellipsis;
           white-space: nowrap;
       }
       
       .pagination-container {
           display: flex;
           justify-content: space-between;
           align-items: center;
           padding: 20px 25px;
           background: var(--gray-50);
           border-top: 1px solid var(--gray-200);
       }
       
       .pagination-info {
           color: var(--gray-600);
           font-size: 14px;
       }
       
       .pagination {
           display: flex;
           gap: 5px;
       }
       
       .page-link {
           padding: 8px 12px;
           border: 1px solid var(--gray-300);
           border-radius: var(--border-radius);
           color: var(--gray-700);
           text-decoration: none;
           transition: var(--transition);
           font-size: 14px;
       }
       
       .page-link:hover {
           background: var(--gray-100);
           border-color: var(--primary-color);
           color: var(--primary-color);
       }
       
       .page-link.active {
           background: var(--primary-color);
           border-color: var(--primary-color);
           color: var(--white);
       }
       
       .info-badge {
           display: inline-flex;
           align-items: center;
           gap: 6px;
           padding: 6px 12px;
           background: var(--gray-100);
           border-radius: 15px;
           font-size: 13px;
           color: var(--gray-700);
           font-weight: 500;
       }
       
       /* تفاصيل السجل في النافذة المنبثقة */
       .log-details {
           max-height: 70vh;
           overflow-y: auto;
       }
       
       .detail-section {
           margin-bottom: 25px;
           padding-bottom: 20px;
           border-bottom: 1px solid var(--gray-200);
       }
       
       .detail-section:last-child {
           border-bottom: none;
       }
       
       .detail-section h4 {
           color: var(--gray-800);
           font-weight: 600;
           margin-bottom: 15px;
           display: flex;
           align-items: center;
           gap: 8px;
       }
       
       .detail-grid {
           display: grid;
           grid-template-columns: repeat(2, 1fr);
           gap: 15px;
       }
       
       .detail-item {
           display: flex;
           flex-direction: column;
           gap: 5px;
       }
       
       .detail-item label {
           font-weight: 600;
           color: var(--gray-600);
           font-size: 13px;
       }
       
       .detail-item span {
           color: var(--gray-800);
           font-size: 14px;
       }
       
       .json-display {
           background: var(--gray-100);
           padding: 15px;
           border-radius: var(--border-radius);
           font-family: 'Courier New', monospace;
           font-size: 12px;
           color: var(--gray-800);
           overflow-x: auto;
           white-space: pre-wrap;
           max-height: 200px;
           overflow-y: auto;
       }
       
       .user-agent {
           background: var(--gray-100);
           padding: 10px;
           border-radius: var(--border-radius);
           font-family: 'Courier New', monospace;
           font-size: 12px;
           color: var(--gray-700);
           word-break: break-all;
       }
       
       .values-section {
           margin-bottom: 15px;
       }
       
       .values-section h5 {
           color: var(--gray-700);
           font-weight: 600;
           margin-bottom: 8px;
           font-size: 14px;
       }
       
       /* تأثيرات بصرية للصفوف */
       .fade-in-row {
           animation: fadeInUp 0.3s ease forwards;
           opacity: 0;
       }
       
       @keyframes fadeInUp {
           from {
               opacity: 0;
               transform: translateY(10px);
           }
           to {
               opacity: 1;
               transform: translateY(0);
           }
       }
       
       .danger-row {
           border-right: 3px solid var(--danger-color);
           background: rgba(229, 57, 53, 0.02);
       }
       
       .success-row {
           border-right: 3px solid var(--success-color);
           background: rgba(67, 160, 71, 0.02);
       }
       
       .warning-row {
           border-right: 3px solid var(--warning-color);
           background: rgba(251, 140, 0, 0.02);
       }
       
       .info-row {
           border-right: 3px solid var(--secondary-color);
           background: rgba(25, 118, 210, 0.02);
       }
       
       .no-logs {
           text-align: center;
           padding: 60px 20px;
           color: var(--gray-500);
       }
       
       .no-logs i {
           font-size: 4rem;
           margin-bottom: 20px;
           opacity: 0.3;
       }
       
       /* الاستجابة للأجهزة المختلفة */
       @media (max-width: 1200px) {
           .logs-stats {
               grid-template-columns: repeat(3, 1fr);
           }
       }
       
       @media (max-width: 768px) {
           .logs-stats {
               grid-template-columns: repeat(2, 1fr);
           }
           
           .filters-row {
               grid-template-columns: 1fr;
           }
           
           .filter-actions {
               flex-direction: column;
           }
           
           .logs-table {
               font-size: 12px;
           }
           
           .logs-table th,
           .logs-table td {
               padding: 8px 6px;
           }
           
           .detail-grid {
               grid-template-columns: 1fr;
           }
           
           .pagination-container {
               flex-direction: column;
               gap: 15px;
           }
       }
       
       @media (max-width: 480px) {
           .logs-stats {
               grid-template-columns: 1fr;
           }
           
           .logs-table th,
           .logs-table td {
               padding: 6px 4px;
           }
           
           .browser-info small {
               max-width: 80px;
           }
       }
   </style>
</body>
</html>