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

// دالة تنظيف وتأمين البيانات
function sanitizeInput($data) {
    return htmlspecialchars(strip_tags(trim($data)));
}

// معالجة الطلبات
$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'add':
            try {
                $name = sanitizeInput($_POST['name']);
                $email = sanitizeInput($_POST['email']);
                $phone = sanitizeInput($_POST['phone']);
                $company = sanitizeInput($_POST['company']);
                
                if (empty($name)) {
                    throw new Exception('اسم العميل مطلوب');
                }
                
                if (!empty($email)) {
                    $stmt = $db->prepare("SELECT id FROM clients WHERE email = ?");
                    $stmt->execute([$email]);
                    if ($stmt->fetchColumn()) {
                        throw new Exception('البريد الإلكتروني موجود بالفعل');
                    }
                }
                
                $stmt = $db->prepare("INSERT INTO clients (name, email, phone, company, address, website, industry, contact_person, contact_position, notes, status, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
                $stmt->execute([
                    $name,
                    $email ?: null,
                    $phone ?: null,
                    $company ?: null,
                    sanitizeInput($_POST['address']) ?: null,
                    sanitizeInput($_POST['website']) ?: null,
                    sanitizeInput($_POST['industry']) ?: null,
                    sanitizeInput($_POST['contact_person']) ?: null,
                    sanitizeInput($_POST['contact_position']) ?: null,
                    sanitizeInput($_POST['notes']) ?: null,
                    $_POST['status'] ?: 'active',
                    $_SESSION['user_id']
                ]);
                
                $message = 'تم إضافة العميل بنجاح';
                $messageType = 'success';
                
                $stmt = $db->prepare("INSERT INTO audit_logs (user_id, action, description, created_at) VALUES (?, 'client_created', ?, NOW())");
                $stmt->execute([$_SESSION['user_id'], 'تم إضافة عميل جديد: ' . $name]);
                
            } catch (Exception $e) {
                $message = 'خطأ في إضافة العميل: ' . $e->getMessage();
                $messageType = 'error';
            }
            break;
            
        case 'edit':
            try {
                $client_id = (int)$_POST['client_id'];
                $name = sanitizeInput($_POST['name']);
                $email = sanitizeInput($_POST['email']);
                
                if (empty($name)) {
                    throw new Exception('اسم العميل مطلوب');
                }
                
                if (!empty($email)) {
                    $stmt = $db->prepare("SELECT id FROM clients WHERE email = ? AND id != ?");
                    $stmt->execute([$email, $client_id]);
                    if ($stmt->fetchColumn()) {
                        throw new Exception('البريد الإلكتروني موجود بالفعل');
                    }
                }
                
                $stmt = $db->prepare("UPDATE clients SET name=?, email=?, phone=?, company=?, address=?, website=?, industry=?, contact_person=?, contact_position=?, notes=?, status=?, updated_at=NOW() WHERE id=?");
                $stmt->execute([
                    $name,
                    $email ?: null,
                    sanitizeInput($_POST['phone']) ?: null,
                    sanitizeInput($_POST['company']) ?: null,
                    sanitizeInput($_POST['address']) ?: null,
                    sanitizeInput($_POST['website']) ?: null,
                    sanitizeInput($_POST['industry']) ?: null,
                    sanitizeInput($_POST['contact_person']) ?: null,
                    sanitizeInput($_POST['contact_position']) ?: null,
                    sanitizeInput($_POST['notes']) ?: null,
                    $_POST['status'] ?: 'active',
                    $client_id
                ]);
                
                $message = 'تم تحديث بيانات العميل بنجاح';
                $messageType = 'success';
                
                $stmt = $db->prepare("INSERT INTO audit_logs (user_id, action, description, created_at) VALUES (?, 'client_updated', ?, NOW())");
                $stmt->execute([$_SESSION['user_id'], 'تم تحديث بيانات العميل: ' . $name]);
                
            } catch (Exception $e) {
                $message = 'خطأ في تحديث بيانات العميل: ' . $e->getMessage();
                $messageType = 'error';
            }
            break;
            
        case 'delete':
            try {
                $client_id = (int)$_POST['client_id'];
                
                $stmt = $db->prepare("SELECT COUNT(*) FROM projects WHERE client_id = ?");
                $stmt->execute([$client_id]);
                $projects_count = $stmt->fetchColumn();
                
                if ($projects_count > 0) {
                    throw new Exception('لا يمكن حذف العميل لوجود مشاريع مرتبطة به');
                }
                
                $stmt = $db->prepare("SELECT name FROM clients WHERE id = ?");
                $stmt->execute([$client_id]);
                $client = $stmt->fetch();
                
                if (!$client) {
                    throw new Exception('العميل غير موجود');
                }
                
                $stmt = $db->prepare("DELETE FROM clients WHERE id = ?");
                $stmt->execute([$client_id]);
                
                $message = 'تم حذف العميل بنجاح';
                $messageType = 'success';
                
                $stmt = $db->prepare("INSERT INTO audit_logs (user_id, action, description, created_at) VALUES (?, 'client_deleted', ?, NOW())");
                $stmt->execute([$_SESSION['user_id'], 'تم حذف العميل: ' . $client['name']]);
                
            } catch (Exception $e) {
                $message = 'خطأ في حذف العميل: ' . $e->getMessage();
                $messageType = 'error';
            }
            break;
    }
}

// إعدادات البحث والفلترة
$search = $_GET['search'] ?? '';
$status_filter = $_GET['status'] ?? '';
$industry_filter = $_GET['industry'] ?? '';
$sort_by = $_GET['sort'] ?? 'created_at';
$sort_order = $_GET['order'] ?? 'DESC';
$page = (int)($_GET['page'] ?? 1);
$per_page = (int)($_GET['per_page'] ?? 10);
$offset = ($page - 1) * $per_page;

$allowed_sorts = ['name', 'company', 'email', 'created_at', 'updated_at', 'status'];
$allowed_orders = ['ASC', 'DESC'];

if (!in_array($sort_by, $allowed_sorts)) $sort_by = 'created_at';
if (!in_array($sort_order, $allowed_orders)) $sort_order = 'DESC';

// بناء استعلام البحث
$where_conditions = [];
$params = [];

if ($search) {
    $where_conditions[] = "(name LIKE ? OR email LIKE ? OR company LIKE ? OR contact_person LIKE ? OR phone LIKE ?)";
    $search_param = "%$search%";
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param, $search_param]);
}

if ($status_filter) {
    $where_conditions[] = "status = ?";
    $params[] = $status_filter;
}

if ($industry_filter) {
    $where_conditions[] = "industry = ?";
    $params[] = $industry_filter;
}

$where_clause = $where_conditions ? "WHERE " . implode(" AND ", $where_conditions) : "";

// جلب العملاء
try {
    // أولاً نجرب استعلام بسيط لنشوف إن في بيانات
    $simple_query = $db->query("SELECT COUNT(*) as total FROM clients");
    $total_check = $simple_query->fetch();
    
    if ($total_check['total'] == 0) {
        // إضافة بيانات تجريبية إذا الجدول فاضي
        $db->exec("INSERT IGNORE INTO clients (name, email, phone, company, address, contact_person, contact_position, status, created_by, created_at) VALUES
            ('شركة التقنية المتقدمة', 'info@advtech.com', '+966501234567', 'شركة التقنية المتقدمة', 'الرياض، حي الملز', 'أحمد محمد', 'مدير تقنية المعلومات', 'active', 1, NOW()),
            ('مؤسسة الإبداع التجاري', 'contact@innovation.com', '+966509876543', 'مؤسسة الإبداع التجاري', 'جدة، حي البلد', 'فاطمة أحمد', 'مديرة التسويق', 'active', 1, NOW()),
            ('شركة المستقبل للتطوير', 'hello@future-dev.com', '+966551122334', 'شركة المستقبل للتطوير', 'الدمام، الكورنيش', 'محمد علي', 'المدير التنفيذي', 'active', 1, NOW())");
    }
    
    // التأكد من أن القيم صحيحة
    $per_page = max(1, min(100, $per_page)); // بين 1 و 100
    $offset = max(0, $offset); // لا يقل عن 0
    
    // بناء الاستعلام مع معاملات آمنة
    $base_query = "SELECT c.*, 
                   COALESCE(u.name, 'غير معروف') as created_by_name, 
                   COALESCE((SELECT COUNT(*) FROM projects p WHERE p.client_id = c.id), 0) as projects_count,
                   COALESCE((SELECT SUM(CASE WHEN p.status = 'completed' THEN 1 ELSE 0 END) FROM projects p WHERE p.client_id = c.id), 0) as completed_projects,
                   (SELECT MAX(p.updated_at) FROM projects p WHERE p.client_id = c.id) as last_project_activity
                   FROM clients c 
                   LEFT JOIN users u ON c.created_by = u.id";
    
    // إضافة شروط البحث
    if ($where_clause) {
        $base_query .= " " . $where_clause;
    }
    
    $base_query .= " ORDER BY c.$sort_by $sort_order LIMIT $per_page OFFSET $offset";
    
    $stmt = $db->prepare($base_query);
    $stmt->execute($params);
    $clients = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // عدد العملاء الإجمالي
    $count_query = "SELECT COUNT(*) FROM clients c";
    if ($where_clause) {
        $count_query .= " " . $where_clause;
    }
    
    $stmt = $db->prepare($count_query);
    $stmt->execute($params);
    $total_clients = $stmt->fetchColumn();
    $total_pages = ceil($total_clients / $per_page);
    
    $stmt = $db->query("SELECT 
        COUNT(*) as total_clients,
        COUNT(CASE WHEN status = 'active' THEN 1 END) as active_clients,
        COUNT(CASE WHEN status = 'inactive' THEN 1 END) as inactive_clients,
        COUNT(CASE WHEN status = 'blocked' THEN 1 END) as blocked_clients,
        COUNT(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 END) as new_clients_month
    FROM clients");
    $clientStats = $stmt->fetch();
    
    $stmt = $db->query("SELECT DISTINCT industry FROM clients WHERE industry IS NOT NULL AND industry != '' ORDER BY industry");
    $industries = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    $stmt = $db->query("SELECT name, company, created_at FROM clients ORDER BY created_at DESC LIMIT 5");
    $recent_clients = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (Exception $e) {
    $clients = [];
    $total_clients = 0;
    $total_pages = 0;
    $clientStats = ['total_clients' => 0, 'active_clients' => 0, 'inactive_clients' => 0, 'blocked_clients' => 0, 'new_clients_month' => 0];
    $industries = [];
    $recent_clients = [];
    error_log('Clients data error: ' . $e->getMessage());
    
    // إظهار الخطأ للتشخيص في بيئة التطوير
    if (isset($_GET['debug'])) {
        $message = 'خطأ في قاعدة البيانات: ' . $e->getMessage();
        $messageType = 'error';
    }
}

$clientStats = [
    'total_clients' => safeNumber($clientStats['total_clients']),
    'active_clients' => safeNumber($clientStats['active_clients']),
    'inactive_clients' => safeNumber($clientStats['inactive_clients']),
    'blocked_clients' => safeNumber($clientStats['blocked_clients']),
    'new_clients_month' => safeNumber($clientStats['new_clients_month'])
];
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إدارة العملاء - Xfera Media</title>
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
                <?php if ($message): ?>
                    <div class="alert alert-<?php echo $messageType; ?>" id="alertMessage">
                        <i class="fas fa-<?php echo $messageType === 'success' ? 'check-circle' : 'exclamation-triangle'; ?>"></i>
                        <?php echo $message; ?>
                        <button type="button" class="alert-close" onclick="closeAlert()">&times;</button>
                    </div>
                <?php endif; ?>

                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="stat-info">
                            <h3 class="stat-number"><?php echo number_format($clientStats['total_clients']); ?></h3>
                            <p class="stat-label">إجمالي العملاء</p>
                            <span class="stat-change positive">
                                <?php echo number_format($clientStats['new_clients_month']); ?> جديد هذا الشهر
                            </span>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-user-check"></i>
                        </div>
                        <div class="stat-info">
                            <h3 class="stat-number"><?php echo number_format($clientStats['active_clients']); ?></h3>
                            <p class="stat-label">العملاء النشطون</p>
                            <span class="stat-change positive">
                                <?php echo $clientStats['total_clients'] > 0 ? round(($clientStats['active_clients'] / $clientStats['total_clients']) * 100, 1) : 0; ?>%
                            </span>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-user-times"></i>
                        </div>
                        <div class="stat-info">
                            <h3 class="stat-number"><?php echo number_format($clientStats['inactive_clients']); ?></h3>
                            <p class="stat-label">غير نشط</p>
                            <span class="stat-change neutral">معلق</span>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-user-slash"></i>
                        </div>
                        <div class="stat-info">
                            <h3 class="stat-number"><?php echo number_format($clientStats['blocked_clients']); ?></h3>
                            <p class="stat-label">محظور</p>
                            <span class="stat-change negative">محظور</span>
                        </div>
                    </div>
                </div>

                <div class="dashboard-grid">
                    <div class="chart-container">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px;">
                            <h3>قائمة العملاء (<?php echo number_format($total_clients); ?>)</h3>
                            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                                <button class="btn-primary" onclick="showAddModal()">
                                    <i class="fas fa-plus"></i> إضافة عميل جديد
                                </button>
                                <?php if (empty($clients) && $total_clients == 0): ?>
                                    <a href="?debug=1" class="btn-secondary" style="text-decoration: none;">
                                        <i class="fas fa-bug"></i> تشخيص المشكلة
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div style="background: #f8f9fa; padding: 20px; border-radius: 8px; margin-bottom: 20px;">
                            <form method="GET" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; align-items: end;">
                                <div>
                                    <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #495057;">البحث</label>
                                    <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" 
                                           placeholder="اسم، شركة، إيميل..." 
                                           style="width: 100%; padding: 8px 12px; border: 1px solid #ddd; border-radius: 6px;">
                                </div>
                                
                                <div>
                                    <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #495057;">الحالة</label>
                                    <select name="status" style="width: 100%; padding: 8px 12px; border: 1px solid #ddd; border-radius: 6px;">
                                        <option value="">جميع الحالات</option>
                                        <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>نشط</option>
                                        <option value="inactive" <?php echo $status_filter === 'inactive' ? 'selected' : ''; ?>>غير نشط</option>
                                        <option value="blocked" <?php echo $status_filter === 'blocked' ? 'selected' : ''; ?>>محظور</option>
                                    </select>
                                </div>
                                
                                <div>
                                    <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #495057;">القطاع</label>
                                    <select name="industry" style="width: 100%; padding: 8px 12px; border: 1px solid #ddd; border-radius: 6px;">
                                        <option value="">جميع القطاعات</option>
                                        <?php if (!empty($industries)): ?>
                                            <?php foreach ($industries as $industry): ?>
                                                <option value="<?php echo htmlspecialchars($industry); ?>" <?php echo $industry_filter === $industry ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($industry); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </select>
                                </div>
                                
                                <div>
                                    <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #495057;">عدد النتائج</label>
                                    <select name="per_page" style="width: 100%; padding: 8px 12px; border: 1px solid #ddd; border-radius: 6px;">
                                        <option value="10" <?php echo $per_page === 10 ? 'selected' : ''; ?>>10</option>
                                        <option value="25" <?php echo $per_page === 25 ? 'selected' : ''; ?>>25</option>
                                        <option value="50" <?php echo $per_page === 50 ? 'selected' : ''; ?>>50</option>
                                        <option value="100" <?php echo $per_page === 100 ? 'selected' : ''; ?>>100</option>
                                    </select>
                                </div>
                                
                                <div style="display: flex; gap: 10px;">
                                    <button type="submit" class="btn-secondary">
                                        <i class="fas fa-search"></i> بحث
                                    </button>
                                    <a href="clients.php" class="btn-secondary" style="text-decoration: none;">
                                        <i class="fas fa-times"></i> مسح
                                    </a>
                                </div>
                            </form>
                        </div>

                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>العميل</th>
                                        <th>الشركة</th>
                                        <th>البريد الإلكتروني</th>
                                        <th>الهاتف</th>
                                        <th>الحالة</th>
                                        <th>المشاريع</th>
                                        <th>آخر نشاط</th>
                                        <th>الإجراءات</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($clients)): ?>
                                        <tr>
                                            <td colspan="8" style="text-align: center; padding: 40px; color: #666;">
                                                <i class="fas fa-users" style="font-size: 3em; margin-bottom: 15px; opacity: 0.3;"></i><br>
                                                <?php if ($total_clients == 0): ?>
                                                    <strong>لا توجد عملاء في النظام</strong><br>
                                                    <small>ابدأ بإضافة عميل جديد باستخدام الزر أعلاه</small><br><br>
                                                    <button class="btn-primary" onclick="showAddModal()">
                                                        <i class="fas fa-plus"></i> إضافة أول عميل
                                                    </button>
                                                <?php else: ?>
                                                    <strong>لا توجد عملاء تطابق معايير البحث</strong>
                                                    <?php if ($search || $status_filter || $industry_filter): ?>
                                                        <br><small>جرب تغيير معايير البحث أو <a href="clients.php">مسح الفلاتر</a></small>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($clients as $client): ?>
                                            <tr>
                                                <td>
                                                    <div style="display: flex; align-items: center; gap: 10px;">
                                                        <div style="width: 35px; height: 35px; border-radius: 50%; background: #007bff; color: white; display: flex; align-items: center; justify-content: center; font-weight: bold; font-size: 14px;">
                                                            <?php echo strtoupper(substr($client['name'], 0, 1)); ?>
                                                        </div>
                                                        <div>
                                                            <strong><?php echo htmlspecialchars($client['name']); ?></strong>
                                                            <?php if ($client['contact_person']): ?>
                                                                <br><small style="color: #666;"><?php echo htmlspecialchars($client['contact_person']); ?></small>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div>
                                                        <?php echo htmlspecialchars($client['company'] ?? '-'); ?>
                                                        <?php if ($client['industry']): ?>
                                                            <br><small style="color: #666;"><?php echo htmlspecialchars($client['industry']); ?></small>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                                <td>
                                                    <?php if ($client['email']): ?>
                                                        <a href="mailto:<?php echo htmlspecialchars($client['email']); ?>" style="color: #007bff; text-decoration: none;">
                                                            <?php echo htmlspecialchars($client['email']); ?>
                                                        </a>
                                                    <?php else: ?>
                                                        -
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($client['phone']): ?>
                                                        <a href="tel:<?php echo htmlspecialchars($client['phone']); ?>" style="color: #007bff; text-decoration: none;">
                                                            <?php echo htmlspecialchars($client['phone']); ?>
                                                        </a>
                                                    <?php else: ?>
                                                        -
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <span class="status-badge status-<?php echo $client['status']; ?>">
                                                        <?php 
                                                        echo $client['status'] === 'active' ? 'نشط' : 
                                                            ($client['status'] === 'inactive' ? 'غير نشط' : 'محظور'); 
                                                        ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div style="display: flex; align-items: center; gap: 5px;">
                                                        <span style="background: #007bff; color: white; padding: 2px 8px; border-radius: 12px; font-size: 12px;">
                                                            <?php echo number_format($client['projects_count']); ?>
                                                        </span>
                                                        <?php if ($client['completed_projects'] > 0): ?>
                                                            <span style="background: #28a745; color: white; padding: 2px 6px; border-radius: 12px; font-size: 11px;">
                                                                <?php echo number_format($client['completed_projects']); ?> ✓
                                                            </span>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                                <td>
                                                    <?php if ($client['last_project_activity']): ?>
                                                        <small style="color: #666;">
                                                            <?php 
                                                            $date = new DateTime($client['last_project_activity']);
                                                            $now = new DateTime();
                                                            $diff = $now->diff($date);
                                                            
                                                            if ($diff->days == 0) {
                                                                echo 'اليوم';
                                                            } elseif ($diff->days == 1) {
                                                                echo 'أمس';
                                                            } elseif ($diff->days < 7) {
                                                                echo $diff->days . ' أيام';
                                                            } elseif ($diff->days < 30) {
                                                                echo round($diff->days / 7) . ' أسابيع';
                                                            } else {
                                                                echo round($diff->days / 30) . ' أشهر';
                                                            }
                                                            ?>
                                                        </small>
                                                    <?php else: ?>
                                                        <small style="color: #999;">لا يوجد</small>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div style="display: flex; gap: 5px;">
                                                        <button onclick="showEditModal(<?php echo htmlspecialchars(json_encode($client)); ?>)" 
                                                                style="background: #28a745; color: white; border: none; padding: 5px 8px; border-radius: 4px; cursor: pointer;" 
                                                                title="تحرير">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                        <button onclick="showClientDetails(<?php echo htmlspecialchars(json_encode($client)); ?>)" 
                                                                style="background: #17a2b8; color: white; border: none; padding: 5px 8px; border-radius: 4px; cursor: pointer;" 
                                                                title="التفاصيل">
                                                            <i class="fas fa-eye"></i>
                                                        </button>
                                                        <?php if ($client['projects_count'] == 0): ?>
                                                            <button onclick="deleteClient(<?php echo $client['id']; ?>, '<?php echo htmlspecialchars($client['name']); ?>')" 
                                                                    style="background: #dc3545; color: white; border: none; padding: 5px 8px; border-radius: 4px; cursor: pointer;" 
                                                                    title="حذف">
                                                                <i class="fas fa-trash"></i>
                                                            </button>
                                                        <?php else: ?>
                                                            <button style="background: #6c757d; color: white; border: none; padding: 5px 8px; border-radius: 4px; cursor: not-allowed;" 
                                                                    title="لا يمكن الحذف - يوجد مشاريع مرتبطة" disabled>
                                                                <i class="fas fa-lock"></i>
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php if ($total_pages > 1): ?>
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 20px; flex-wrap: wrap; gap: 15px;">
                                <div style="color: #666; font-size: 14px;">
                                    عرض <?php echo number_format(($page - 1) * $per_page + 1); ?> - 
                                    <?php echo number_format(min($page * $per_page, $total_clients)); ?> 
                                    من <?php echo number_format($total_clients); ?> عميل
                                </div>
                                
                                <div style="display: flex; gap: 10px;">
                                    <?php if ($page > 1): ?>
                                        <a href="?page=1&<?php echo http_build_query(array_filter(['search' => $search, 'status' => $status_filter, 'industry' => $industry_filter, 'sort' => $sort_by, 'order' => $sort_order, 'per_page' => $per_page])); ?>" 
                                           style="padding: 8px 12px; border: 1px solid #ddd; border-radius: 4px; text-decoration: none; color: #333;">
                                            <i class="fas fa-angle-double-right"></i>
                                        </a>
                                        <a href="?page=<?php echo $page - 1; ?>&<?php echo http_build_query(array_filter(['search' => $search, 'status' => $status_filter, 'industry' => $industry_filter, 'sort' => $sort_by, 'order' => $sort_order, 'per_page' => $per_page])); ?>" 
                                           style="padding: 8px 12px; border: 1px solid #ddd; border-radius: 4px; text-decoration: none; color: #333;">
                                            <i class="fas fa-angle-right"></i>
                                        </a>
                                    <?php endif; ?>
                                    
                                    <?php 
                                    $start = max(1, $page - 2);
                                    $end = min($total_pages, $page + 2);
                                    for ($i = $start; $i <= $end; $i++): 
                                    ?>
                                        <a href="?page=<?php echo $i; ?>&<?php echo http_build_query(array_filter(['search' => $search, 'status' => $status_filter, 'industry' => $industry_filter, 'sort' => $sort_by, 'order' => $sort_order, 'per_page' => $per_page])); ?>" 
                                           style="padding: 8px 12px; border: 1px solid #ddd; border-radius: 4px; text-decoration: none; <?php echo $i === $page ? 'background: #007bff; color: white; border-color: #007bff;' : 'color: #333;'; ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    <?php endfor; ?>
                                    
                                    <?php if ($page < $total_pages): ?>
                                        <a href="?page=<?php echo $page + 1; ?>&<?php echo http_build_query(array_filter(['search' => $search, 'status' => $status_filter, 'industry' => $industry_filter, 'sort' => $sort_by, 'order' => $sort_order, 'per_page' => $per_page])); ?>" 
                                           style="padding: 8px 12px; border: 1px solid #ddd; border-radius: 4px; text-decoration: none; color: #333;">
                                            <i class="fas fa-angle-left"></i>
                                        </a>
                                        <a href="?page=<?php echo $total_pages; ?>&<?php echo http_build_query(array_filter(['search' => $search, 'status' => $status_filter, 'industry' => $industry_filter, 'sort' => $sort_by, 'order' => $sort_order, 'per_page' => $per_page])); ?>" 
                                           style="padding: 8px 12px; border: 1px solid #ddd; border-radius: 4px; text-decoration: none; color: #333;">
                                            <i class="fas fa-angle-double-left"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="activities-container">
                        <h3>أحدث العملاء</h3>
                        <div class="activity-list">
                            <?php if (empty($recent_clients)): ?>
                                <div style="text-align: center; padding: 20px; color: #666;">
                                    <i class="fas fa-user-plus" style="font-size: 2rem; margin-bottom: 10px; opacity: 0.5;"></i>
                                    <p>لا توجد عملاء جدد</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($recent_clients as $client): ?>
                                    <div class="activity-item">
                                        <div class="activity-icon">
                                            <i class="fas fa-user-plus"></i>
                                        </div>
                                        <div class="activity-content">
                                            <p><?php echo htmlspecialchars($client['name']); ?></p>
                                            <?php if ($client['company']): ?>
                                                <small style="color: #666;"><?php echo htmlspecialchars($client['company']); ?></small><br>
                                            <?php endif; ?>
                                            <span class="activity-time">
                                                <?php 
                                                $time = new DateTime($client['created_at']);
                                                $now = new DateTime();
                                                $diff = $now->diff($time);
                                                
                                                if ($diff->days > 0) {
                                                    echo $diff->days . ' يوم';
                                                } elseif ($diff->h > 0) {
                                                    echo $diff->h . ' ساعة';
                                                } else {
                                                    echo $diff->i . ' دقيقة';
                                                }
                                                ?>
                                            </span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Modal إضافة/تحرير العميل -->
    <div id="clientModal" style="display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); align-items: center; justify-content: center;">
        <div style="background: white; border-radius: 8px; width: 90%; max-width: 900px; max-height: 90vh; overflow-y: auto;">
            <div style="display: flex; justify-content: space-between; align-items: center; padding: 20px; border-bottom: 1px solid #eee;">
                <h3 id="modalTitle" style="margin: 0;">إضافة عميل جديد</h3>
                <button onclick="closeModal()" style="background: none; border: none; font-size: 24px; cursor: pointer;">&times;</button>
            </div>
            
            <form id="clientForm" method="POST" style="padding: 20px;">
                <input type="hidden" name="action" id="formAction" value="add">
                <input type="hidden" name="client_id" id="clientId">
                
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px;">
                    <div>
                        <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #495057;">الاسم *</label>
                        <input type="text" id="name" name="name" required 
                               style="width: 100%; padding: 10px 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 14px;">
                    </div>
                    
                    <div>
                        <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #495057;">الشركة</label>
                        <input type="text" id="company" name="company" 
                               style="width: 100%; padding: 10px 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 14px;">
                    </div>
                    
                    <div>
                        <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #495057;">البريد الإلكتروني</label>
                        <input type="email" id="email" name="email" 
                               style="width: 100%; padding: 10px 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 14px;">
                    </div>
                    
                    <div>
                        <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #495057;">الهاتف</label>
                        <input type="tel" id="phone" name="phone" 
                               style="width: 100%; padding: 10px 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 14px;">
                    </div>
                    
                    <div>
                        <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #495057;">الموقع الإلكتروني</label>
                        <input type="url" id="website" name="website" placeholder="https://example.com"
                               style="width: 100%; padding: 10px 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 14px;">
                    </div>
                    
                    <div>
                        <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #495057;">القطاع</label>
                        <input type="text" id="industry" name="industry" 
                               style="width: 100%; padding: 10px 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 14px;"
                               list="industryList">
                        <datalist id="industryList">
                            <?php if (!empty($industries)): ?>
                                <?php foreach ($industries as $industry): ?>
                                    <option value="<?php echo htmlspecialchars($industry); ?>"></option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </datalist>
                    </div>
                    
                    <div>
                        <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #495057;">الشخص المسؤول</label>
                        <input type="text" id="contact_person" name="contact_person" 
                               style="width: 100%; padding: 10px 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 14px;">
                    </div>
                    
                    <div>
                        <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #495057;">المنصب</label>
                        <input type="text" id="contact_position" name="contact_position" 
                               style="width: 100%; padding: 10px 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 14px;">
                    </div>
                    
                    <div style="grid-column: 1 / -1;">
                        <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #495057;">العنوان</label>
                        <textarea id="address" name="address" rows="3" 
                                  style="width: 100%; padding: 10px 12px; border: 1px solid #ddd; border-radius: 6px; resize: vertical; font-size: 14px; font-family: 'Cairo', sans-serif;"></textarea>
                    </div>
                    
                    <div style="grid-column: 1 / -1;">
                        <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #495057;">ملاحظات</label>
                        <textarea id="notes" name="notes" rows="3" 
                                  style="width: 100%; padding: 10px 12px; border: 1px solid #ddd; border-radius: 6px; resize: vertical; font-size: 14px; font-family: 'Cairo', sans-serif;"></textarea>
                    </div>
                    
                    <div>
                        <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #495057;">الحالة</label>
                        <select id="status" name="status" 
                                style="width: 100%; padding: 10px 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 14px;">
                            <option value="active">نشط</option>
                            <option value="inactive">غير نشط</option>
                            <option value="blocked">محظور</option>
                        </select>
                    </div>
                </div>
                
                <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 30px; padding-top: 20px; border-top: 1px solid #eee;">
                    <button type="submit" class="btn-primary">
                        <i class="fas fa-save"></i> حفظ
                    </button>
                    <button type="button" onclick="closeModal()" class="btn-secondary">
                        <i class="fas fa-times"></i> إلغاء
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal تفاصيل العميل -->
    <div id="clientDetailsModal" style="display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); align-items: center; justify-content: center;">
        <div style="background: white; border-radius: 8px; width: 90%; max-width: 800px; max-height: 90vh; overflow-y: auto;">
            <div style="display: flex; justify-content: space-between; align-items: center; padding: 20px; border-bottom: 1px solid #eee;">
                <h3 style="margin: 0;">تفاصيل العميل</h3>
                <button onclick="closeDetailsModal()" style="background: none; border: none; font-size: 24px; cursor: pointer;">&times;</button>
            </div>
            <div id="clientDetailsContent" style="padding: 20px;">
                <!-- سيتم ملء المحتوى بواسطة JavaScript -->
            </div>
        </div>
    </div>

    <script>
        function showAddModal() {
            document.getElementById('modalTitle').textContent = 'إضافة عميل جديد';
            document.getElementById('formAction').value = 'add';
            document.getElementById('clientForm').reset();
            document.getElementById('clientModal').style.display = 'flex';
        }

        function showEditModal(client) {
            document.getElementById('modalTitle').textContent = 'تحرير بيانات العميل';
            document.getElementById('formAction').value = 'edit';
            document.getElementById('clientId').value = client.id;
            
            document.getElementById('name').value = client.name || '';
            document.getElementById('company').value = client.company || '';
            document.getElementById('email').value = client.email || '';
            document.getElementById('phone').value = client.phone || '';
            document.getElementById('website').value = client.website || '';
            document.getElementById('industry').value = client.industry || '';
            document.getElementById('contact_person').value = client.contact_person || '';
            document.getElementById('contact_position').value = client.contact_position || '';
            document.getElementById('address').value = client.address || '';
            document.getElementById('notes').value = client.notes || '';
            document.getElementById('status').value = client.status || 'active';
            
            document.getElementById('clientModal').style.display = 'flex';
        }

        function showClientDetails(client) {
            const detailsContent = document.getElementById('clientDetailsContent');
            detailsContent.innerHTML = `
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 15px;">
                    <div style="padding: 15px; background: #f8f9fa; border-radius: 6px;">
                        <strong style="color: #666;">الاسم:</strong><br>
                        <span style="font-size: 16px;">${client.name || '-'}</span>
                    </div>
                    <div style="padding: 15px; background: #f8f9fa; border-radius: 6px;">
                        <strong style="color: #666;">الشركة:</strong><br>
                        <span>${client.company || '-'}</span>
                    </div>
                    <div style="padding: 15px; background: #f8f9fa; border-radius: 6px;">
                        <strong style="color: #666;">البريد الإلكتروني:</strong><br>
                        <span>${client.email ? '<a href="mailto:' + client.email + '" style="color: #007bff;">' + client.email + '</a>' : '-'}</span>
                    </div>
                    <div style="padding: 15px; background: #f8f9fa; border-radius: 6px;">
                        <strong style="color: #666;">الهاتف:</strong><br>
                        <span>${client.phone ? '<a href="tel:' + client.phone + '" style="color: #007bff;">' + client.phone + '</a>' : '-'}</span>
                    </div>
                    <div style="padding: 15px; background: #f8f9fa; border-radius: 6px;">
                        <strong style="color: #666;">الموقع الإلكتروني:</strong><br>
                        <span>${client.website ? '<a href="' + client.website + '" target="_blank" style="color: #007bff;">' + client.website + '</a>' : '-'}</span>
                    </div>
                    <div style="padding: 15px; background: #f8f9fa; border-radius: 6px;">
                        <strong style="color: #666;">القطاع:</strong><br>
                        <span>${client.industry || '-'}</span>
                    </div>
                    <div style="padding: 15px; background: #f8f9fa; border-radius: 6px;">
                        <strong style="color: #666;">الشخص المسؤول:</strong><br>
                        <span>${client.contact_person || '-'}</span>
                    </div>
                    <div style="padding: 15px; background: #f8f9fa; border-radius: 6px;">
                        <strong style="color: #666;">المنصب:</strong><br>
                        <span>${client.contact_position || '-'}</span>
                    </div>
                    <div style="padding: 15px; background: #f8f9fa; border-radius: 6px; grid-column: 1 / -1;">
                        <strong style="color: #666;">العنوان:</strong><br>
                        <span>${client.address || '-'}</span>
                    </div>
                    <div style="padding: 15px; background: #f8f9fa; border-radius: 6px; grid-column: 1 / -1;">
                        <strong style="color: #666;">ملاحظات:</strong><br>
                        <span>${client.notes || '-'}</span>
                    </div>
                    <div style="padding: 15px; background: #f8f9fa; border-radius: 6px;">
                        <strong style="color: #666;">الحالة:</strong><br>
                        <span class="status-badge status-${client.status}">
                            ${client.status === 'active' ? 'نشط' : 
                              client.status === 'inactive' ? 'غير نشط' : 'محظور'}
                        </span>
                    </div>
                    <div style="padding: 15px; background: #f8f9fa; border-radius: 6px;">
                        <strong style="color: #666;">عدد المشاريع:</strong><br>
                        <span style="font-size: 18px; font-weight: bold; color: #007bff;">${client.projects_count || 0}</span>
                    </div>
                    <div style="padding: 15px; background: #f8f9fa; border-radius: 6px;">
                        <strong style="color: #666;">تاريخ الإضافة:</strong><br>
                        <span>${new Date(client.created_at).toLocaleDateString('ar-SA')}</span>
                    </div>
                    <div style="padding: 15px; background: #f8f9fa; border-radius: 6px;">
                        <strong style="color: #666;">أضيف بواسطة:</strong><br>
                        <span>${client.created_by_name || '-'}</span>
                    </div>
                </div>
            `;
            document.getElementById('clientDetailsModal').style.display = 'flex';
        }

        function deleteClient(id, name) {
            if (confirm(`هل أنت متأكد من حذف العميل "${name}"؟\n\nهذا الإجراء لا يمكن التراجع عنه.`)) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="client_id" value="${id}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        function closeModal() {
            document.getElementById('clientModal').style.display = 'none';
        }

        function closeDetailsModal() {
            document.getElementById('clientDetailsModal').style.display = 'none';
        }

        function closeAlert() {
            document.getElementById('alertMessage').style.display = 'none';
        }

        window.onclick = function(event) {
            const modal = document.getElementById('clientModal');
            const detailsModal = document.getElementById('clientDetailsModal');
            
            if (event.target === modal) {
                closeModal();
            }
            if (event.target === detailsModal) {
                closeDetailsModal();
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            const alert = document.getElementById('alertMessage');
            if (alert) {
                setTimeout(() => {
                    alert.style.opacity = '0';
                    setTimeout(() => {
                        alert.style.display = 'none';
                    }, 300);
                }, 5000);
            }
        });

        document.getElementById('clientForm').addEventListener('submit', function(e) {
            const name = document.getElementById('name').value.trim();
            if (!name) {
                e.preventDefault();
                alert('اسم العميل مطلوب');
                document.getElementById('name').focus();
                return;
            }
            
            const email = document.getElementById('email').value.trim();
            if (email && !isValidEmail(email)) {
                e.preventDefault();
                alert('يرجى إدخال بريد إلكتروني صحيح');
                document.getElementById('email').focus();
                return;
            }
            
            const website = document.getElementById('website').value.trim();
            if (website && !isValidUrl(website)) {
                e.preventDefault();
                alert('يرجى إدخال رابط موقع صحيح');
                document.getElementById('website').focus();
                return;
            }
        });

        function isValidEmail(email) {
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            return emailRegex.test(email);
        }

        function isValidUrl(url) {
            try {
                new URL(url);
                return true;
            } catch {
                return false;
            }
        }
    </script>

    <style>
        .alert {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            position: relative;
            transition: opacity 0.3s ease;
        }

        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .alert-close {
            position: absolute;
            left: 15px;
            background: none;
            border: none;
            font-size: 18px;
            cursor: pointer;
            color: inherit;
            opacity: 0.7;
        }

        .alert-close:hover {
            opacity: 1;
        }

        .btn-primary {
            background: #007bff;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 6px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .btn-primary:hover {
            background: #0056b3;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 123, 255, 0.2);
        }

        .btn-secondary {
            background: #6c757d;
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 6px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .btn-secondary:hover {
            background: #545b62;
            transform: translateY(-1px);
        }

        .table-responsive {
            overflow-x: auto;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }

        .table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            border-radius: 8px;
            overflow: hidden;
        }

        .table th {
            background: #f8f9fa;
            padding: 12px 15px;
            text-align: right;
            font-weight: 600;
            color: #495057;
            border-bottom: 1px solid #dee2e6;
            white-space: nowrap;
        }

        .table td {
            padding: 12px 15px;
            border-bottom: 1px solid #dee2e6;
            vertical-align: middle;
        }

        .table tbody tr:hover {
            background: #f8f9fa;
        }

        .table tbody tr:last-child td {
            border-bottom: none;
        }

        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            display: inline-block;
        }

        .status-active {
            background: #d4edda;
            color: #155724;
        }

        .status-inactive {
            background: #fff3cd;
            color: #856404;
        }

        .status-blocked {
            background: #f8d7da;
            color: #721c24;
        }

        .activity-item {
            padding: 15px;
            border-bottom: 1px solid #eee;
            transition: background-color 0.3s ease;
        }

        .activity-item:hover {
            background: #f8f9fa;
        }

        .activity-item:last-child {
            border-bottom: none;
        }

        .activity-icon {
            width: 35px;
            height: 35px;
            border-radius: 50%;
            background: #e3f2fd;
            color: #1976d2;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-left: 10px;
            float: right;
        }

        .activity-content {
            margin-right: 50px;
        }

        .activity-time {
            font-size: 12px;
            color: #666;
        }

        @media (max-width: 768px) {
            .dashboard-grid {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 15px;
            }
            
            .table {
                font-size: 14px;
            }
            
            .table th,
            .table td {
                padding: 8px 10px;
            }
            
            .btn-primary,
            .btn-secondary {
                padding: 8px 12px;
                font-size: 13px;
            }
        }

        @media (max-width: 480px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .table th,
            .table td {
                padding: 6px 8px;
                font-size: 13px;
            }
        }
    </style>
</body>
</html>