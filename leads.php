<?php
session_start();

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    echo '<script>window.location.href = "index.php";</script>';
    exit();
}

require_once 'config/config.php';
require_once 'config/database.php';
require_once 'classes/User.php';

$message = '';
$messageType = '';
$database = new Database();
$db = $database->getConnection();

// فحص الصلاحيات - الادمن والسيلز فقط
$userRole = $_SESSION['user_role'];
if (!in_array($userRole, ['super_admin', 'admin', 'sales'])) {
    echo '<script>window.location.href = "dashboard.php?error=access_denied";</script>';
    exit();
}

// دالة حماية من null
function safeNumber($value, $default = 0) {
    return $value !== null && is_numeric($value) ? (float)$value : (float)$default;
}

// دالة تنسيق المبالغ
function formatCurrency($amount) {
    return number_format(safeNumber($amount), 2) . ' ريال';
}

// معالجة الإجراءات
if ($_POST && isset($_POST['action'])) {
    if (in_array($userRole, ['super_admin', 'admin', 'sales'])) {
        switch ($_POST['action']) {
            case 'create_lead':
                try {
                    $stmt = $db->prepare("
                        INSERT INTO leads (name, email, phone, company, position, source, status, 
                                         interest_level, estimated_value, expected_close_date, notes, 
                                         assigned_to, created_by) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    
                    $result = $stmt->execute([
                        $_POST['name'],
                        $_POST['email'],
                        $_POST['phone'],
                        $_POST['company'],
                        $_POST['position'],
                        $_POST['source'],
                        'new',
                        $_POST['interest_level'],
                        $_POST['estimated_value'] ?: null,
                        $_POST['expected_close_date'] ?: null,
                        $_POST['notes'],
                        $_POST['assigned_to'] ?: $_SESSION['user_id'],
                        $_SESSION['user_id']
                    ]);
                    
                    if ($result) {
                        $message = 'تم إضافة العميل المحتمل بنجاح';
                        $messageType = 'success';
                        
                        // تسجيل النشاط
                        $userObj = new User($db);
                        $userObj->logActivity($_SESSION['user_id'], 'lead_created', 'تم إضافة عميل محتمل جديد: ' . $_POST['name']);
                    }
                } catch (Exception $e) {
                    $message = 'خطأ: ' . $e->getMessage();
                    $messageType = 'error';
                }
                break;
                
            case 'update_lead':
                try {
                    $stmt = $db->prepare("
                        UPDATE leads 
                        SET name = ?, email = ?, phone = ?, company = ?, position = ?, 
                            source = ?, status = ?, interest_level = ?, estimated_value = ?, 
                            expected_close_date = ?, notes = ?, assigned_to = ?
                        WHERE id = ?
                    ");
                    
                    $result = $stmt->execute([
                        $_POST['name'],
                        $_POST['email'],
                        $_POST['phone'],
                        $_POST['company'],
                        $_POST['position'],
                        $_POST['source'],
                        $_POST['status'],
                        $_POST['interest_level'],
                        $_POST['estimated_value'] ?: null,
                        $_POST['expected_close_date'] ?: null,
                        $_POST['notes'],
                        $_POST['assigned_to'],
                        $_POST['id']
                    ]);
                    
                    if ($result) {
                        $message = 'تم تحديث بيانات العميل بنجاح';
                        $messageType = 'success';
                        
                        // تسجيل النشاط
                        $userObj = new User($db);
                        $userObj->logActivity($_SESSION['user_id'], 'lead_updated', 'تم تحديث بيانات العميل: ' . $_POST['name']);
                    }
                } catch (Exception $e) {
                    $message = 'خطأ: ' . $e->getMessage();
                    $messageType = 'error';
                }
                break;
                
            case 'delete_lead':
                try {
                    // الحصول على اسم العميل أولاً
                    $stmt = $db->prepare("SELECT name FROM leads WHERE id = ?");
                    $stmt->execute([$_POST['id']]);
                    $leadName = $stmt->fetchColumn();
                    
                    // حذف العميل
                    $stmt = $db->prepare("DELETE FROM leads WHERE id = ?");
                    $result = $stmt->execute([$_POST['id']]);
                    
                    if ($result) {
                        $message = 'تم حذف العميل بنجاح';
                        $messageType = 'success';
                        
                        // تسجيل النشاط
                        $userObj = new User($db);
                        $userObj->logActivity($_SESSION['user_id'], 'lead_deleted', 'تم حذف العميل: ' . $leadName);
                    }
                } catch (Exception $e) {
                    $message = 'خطأ: ' . $e->getMessage();
                    $messageType = 'error';
                }
                break;
                
            case 'update_status':
                try {
                    $stmt = $db->prepare("UPDATE leads SET status = ? WHERE id = ?");
                    $result = $stmt->execute([$_POST['new_status'], $_POST['lead_id']]);
                    
                    if ($result) {
                        echo json_encode(['success' => true]);
                        exit();
                    }
                } catch (Exception $e) {
                    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
                    exit();
                }
                break;
        }
    }
}

// جلب بيانات العملاء المحتملين
try {
    if ($userRole == 'sales') {
        // السيلز يرى العملاء المكلف بهم فقط
        $stmt = $db->prepare("
            SELECT l.*, u.name as assigned_to_name 
            FROM leads l 
            LEFT JOIN users u ON l.assigned_to = u.id 
            WHERE l.assigned_to = ?
            ORDER BY l.created_at DESC
        ");
        $stmt->execute([$_SESSION['user_id']]);
    } else {
        // الادمن يرى جميع العملاء
        $stmt = $db->prepare("
            SELECT l.*, u.name as assigned_to_name 
            FROM leads l 
            LEFT JOIN users u ON l.assigned_to = u.id 
            ORDER BY l.created_at DESC
        ");
        $stmt->execute();
    }
    $leads = $stmt->fetchAll();
    
    // جلب موظفي المبيعات والادمن
    $stmt = $db->query("SELECT id, name FROM users WHERE role IN ('admin', 'sales', 'super_admin') AND status = 'active' ORDER BY name");
    $salesTeam = $stmt->fetchAll();
    
    // إحصائيات العملاء المحتملين
    if ($userRole == 'sales') {
        $stmt = $db->prepare("
            SELECT 
                COUNT(*) as total_leads,
                COUNT(CASE WHEN status = 'new' THEN 1 END) as new_leads,
                COUNT(CASE WHEN status = 'qualified' THEN 1 END) as qualified_leads,
                COUNT(CASE WHEN status = 'won' THEN 1 END) as won_leads,
                COUNT(CASE WHEN status = 'lost' THEN 1 END) as lost_leads,
                SUM(COALESCE(estimated_value, 0)) as total_value
            FROM leads 
            WHERE assigned_to = ?
        ");
        $stmt->execute([$_SESSION['user_id']]);
    } else {
        $stmt = $db->query("
            SELECT 
                COUNT(*) as total_leads,
                COUNT(CASE WHEN status = 'new' THEN 1 END) as new_leads,
                COUNT(CASE WHEN status = 'qualified' THEN 1 END) as qualified_leads,
                COUNT(CASE WHEN status = 'won' THEN 1 END) as won_leads,
                COUNT(CASE WHEN status = 'lost' THEN 1 END) as lost_leads,
                SUM(COALESCE(estimated_value, 0)) as total_value
            FROM leads
        ");
    }
    $leadStats = $stmt->fetch();
    
    // تنظيف الإحصائيات من null
    $leadStats = [
        'total_leads' => safeNumber($leadStats['total_leads']),
        'new_leads' => safeNumber($leadStats['new_leads']),
        'qualified_leads' => safeNumber($leadStats['qualified_leads']),
        'won_leads' => safeNumber($leadStats['won_leads']),
        'lost_leads' => safeNumber($leadStats['lost_leads']),
        'total_value' => safeNumber($leadStats['total_value'])
    ];
    
} catch (Exception $e) {
    $leads = [];
    $salesTeam = [];
    $leadStats = ['total_leads' => 0, 'new_leads' => 0, 'qualified_leads' => 0, 'won_leads' => 0, 'lost_leads' => 0, 'total_value' => 0];
    $message = 'خطأ في جلب البيانات: ' . $e->getMessage();
    $messageType = 'error';
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>العملاء المحتملين - Xfera Media</title>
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
                    <div class="alert alert-<?php echo $messageType; ?>">
                        <i class="fas fa-<?php echo $messageType == 'success' ? 'check-circle' : 'exclamation-triangle'; ?>"></i>
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php endif; ?>

                <div class="page-header">
                    <h1>العملاء المحتملين</h1>
                    <div class="header-actions">
                        <div class="leads-filters">
                            <select id="statusFilter" onchange="filterLeads()">
                                <option value="">جميع الحالات</option>
                                <option value="new">جديد</option>
                                <option value="contacted">تم التواصل</option>
                                <option value="qualified">مؤهل</option>
                                <option value="proposal">عرض سعر</option>
                                <option value="negotiation">تفاوض</option>
                                <option value="won">تم الإغلاق</option>
                                <option value="lost">خسارة</option>
                            </select>
                            <select id="sourceFilter" onchange="filterLeads()">
                                <option value="">جميع المصادر</option>
                                <option value="website">الموقع الإلكتروني</option>
                                <option value="social_media">وسائل التواصل</option>
                                <option value="referral">إحالة</option>
                                <option value="cold_call">اتصال مباشر</option>
                                <option value="exhibition">معرض</option>
                                <option value="other">أخرى</option>
                            </select>
                        </div>
                        <button class="btn btn-primary" onclick="openModal('addLeadModal')">
                            <i class="fas fa-plus"></i>
                            إضافة عميل محتمل
                        </button>
                    </div>
                </div>

                <!-- إحصائيات العملاء المحتملين -->
                <div class="leads-stats">
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="stat-info">
                            <h3><?php echo number_format($leadStats['total_leads']); ?></h3>
                            <p>إجمالي العملاء</p>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-star"></i>
                        </div>
                        <div class="stat-info">
                            <h3><?php echo number_format($leadStats['new_leads']); ?></h3>
                            <p>عملاء جدد</p>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-check-circle"></i>
                        </div>
                        <div class="stat-info">
                            <h3><?php echo number_format($leadStats['qualified_leads']); ?></h3>
                            <p>عملاء مؤهلين</p>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-trophy"></i>
                        </div>
                        <div class="stat-info">
                            <h3><?php echo number_format($leadStats['won_leads']); ?></h3>
                            <p>عمليات إغلاق ناجحة</p>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-money-bill-wave"></i>
                        </div>
                        <div class="stat-info">
                            <h3><?php echo formatCurrency($leadStats['total_value']); ?></h3>
                            <p>القيمة المقدرة الإجمالية</p>
                        </div>
                    </div>
                </div>

                <!-- جدول العملاء المحتملين -->
                <div class="leads-table-container">
                    <?php if (empty($leads)): ?>
                        <div class="no-leads">
                            <i class="fas fa-handshake"></i>
                            <h3>لا يوجد عملاء محتملين</h3>
                            <p>ابدأ بإضافة عملاء محتملين جدد</p>
                            <button class="btn btn-primary" onclick="openModal('addLeadModal')">
                                <i class="fas fa-plus"></i>
                                إضافة عميل محتمل
                            </button>
                        </div>
                    <?php else: ?>
                        <table class="leads-table">
                            <thead>
                                <tr>
                                    <th>الاسم</th>
                                    <th>الشركة</th>
                                    <th>الاتصال</th>
                                    <th>المصدر</th>
                                    <th>الحالة</th>
                                    <th>مستوى الاهتمام</th>
                                    <th>القيمة المقدرة</th>
                                    <th>مكلف إلى</th>
                                    <th>الإجراءات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($leads as $lead): ?>
                                    <tr data-status="<?php echo $lead['status']; ?>" data-source="<?php echo $lead['source']; ?>">
                                        <td>
                                            <div class="lead-info">
                                                <strong><?php echo htmlspecialchars($lead['name']); ?></strong>
                                                <?php if ($lead['position']): ?>
                                                    <small><?php echo htmlspecialchars($lead['position']); ?></small>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td><?php echo htmlspecialchars($lead['company'] ?? 'غير محدد'); ?></td>
                                        <td>
                                            <div class="contact-info">
                                                <?php if ($lead['email']): ?>
                                                    <div><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($lead['email']); ?></div>
                                                <?php endif; ?>
                                                <?php if ($lead['phone']): ?>
                                                    <div><i class="fas fa-phone"></i> <?php echo htmlspecialchars($lead['phone']); ?></div>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="source-badge source-<?php echo $lead['source']; ?>">
                                                <?php 
                                                $sources = [
                                                    'website' => 'الموقع',
                                                    'social_media' => 'وسائل التواصل',
                                                    'referral' => 'إحالة',
                                                    'cold_call' => 'اتصال مباشر',
                                                    'exhibition' => 'معرض',
                                                    'other' => 'أخرى'
                                                ];
                                                echo $sources[$lead['source']] ?? $lead['source']; 
                                                ?>
                                            </span>
                                        </td>
                                        <td>
                                            <select class="status-select" onchange="updateLeadStatus(<?php echo $lead['id']; ?>, this.value)">
                                                <option value="new" <?php echo $lead['status'] == 'new' ? 'selected' : ''; ?>>جديد</option>
                                                <option value="contacted" <?php echo $lead['status'] == 'contacted' ? 'selected' : ''; ?>>تم التواصل</option>
                                                <option value="qualified" <?php echo $lead['status'] == 'qualified' ? 'selected' : ''; ?>>مؤهل</option>
                                                <option value="proposal" <?php echo $lead['status'] == 'proposal' ? 'selected' : ''; ?>>عرض سعر</option>
                                                <option value="negotiation" <?php echo $lead['status'] == 'negotiation' ? 'selected' : ''; ?>>تفاوض</option>
                                                <option value="won" <?php echo $lead['status'] == 'won' ? 'selected' : ''; ?>>تم الإغلاق</option>
                                                <option value="lost" <?php echo $lead['status'] == 'lost' ? 'selected' : ''; ?>>خسارة</option>
                                            </select>
                                        </td>
                                        <td>
                                            <span class="interest-badge interest-<?php echo $lead['interest_level']; ?>">
                                                <?php 
                                                $interests = [
                                                    'low' => 'منخفض',
                                                    'medium' => 'متوسط',
                                                    'high' => 'عالي'
                                                ];
                                                echo $interests[$lead['interest_level']] ?? $lead['interest_level']; 
                                                ?>
                                            </span>
                                        </td>
                                        <td class="currency"><?php echo formatCurrency($lead['estimated_value']); ?></td>
                                        <td><?php echo htmlspecialchars($lead['assigned_to_name'] ?? 'غير محدد'); ?></td>
                                        <td>
                                            <div class="action-buttons">
                                                <button class="btn btn-secondary btn-sm" onclick="viewLead(<?php echo $lead['id']; ?>)" title="عرض">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                                <button class="btn btn-primary btn-sm" onclick="editLead(<?php echo htmlspecialchars(json_encode($lead)); ?>)" title="تعديل">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <?php if (in_array($userRole, ['super_admin', 'admin'])): ?>
                                                <button class="btn btn-danger btn-sm" onclick="deleteLead(<?php echo $lead['id']; ?>, '<?php echo htmlspecialchars($lead['name']); ?>')" title="حذف">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>

    <!-- Add Lead Modal -->
    <div id="addLeadModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('addLeadModal')">&times;</span>
            <h2>إضافة عميل محتمل جديد</h2>
            <form method="POST" id="addLeadForm">
                <input type="hidden" name="action" value="create_lead">
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="add_name">الاسم الكامل</label>
                        <input type="text" id="add_name" name="name" required>
                    </div>
                    <div class="form-group">
                        <label for="add_company">اسم الشركة</label>
                        <input type="text" id="add_company" name="company">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="add_email">البريد الإلكتروني</label>
                        <input type="email" id="add_email" name="email">
                    </div>
                    <div class="form-group">
                        <label for="add_phone">رقم الهاتف</label>
                        <input type="text" id="add_phone" name="phone">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="add_position">المنصب</label>
                        <input type="text" id="add_position" name="position">
                    </div>
                    <div class="form-group">
                        <label for="add_source">مصدر العميل</label>
                        <select id="add_source" name="source" required>
                            <option value="website">الموقع الإلكتروني</option>
                            <option value="social_media">وسائل التواصل الاجتماعي</option>
                            <option value="referral">إحالة</option>
                            <option value="cold_call">اتصال مباشر</option>
                            <option value="exhibition">معرض</option>
                            <option value="other">أخرى</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="add_interest_level">مستوى الاهتمام</label>
                        <select id="add_interest_level" name="interest_level" required>
                            <option value="low">منخفض</option>
                            <option value="medium" selected>متوسط</option>
                            <option value="high">عالي</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="add_estimated_value">القيمة المقدرة (ريال)</label>
                        <input type="number" id="add_estimated_value" name="estimated_value" step="0.01" min="0">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="add_expected_close_date">تاريخ الإغلاق المتوقع</label>
                        <input type="date" id="add_expected_close_date" name="expected_close_date">
                    </div>
                    <div class="form-group">
                        <label for="add_assigned_to">مكلف إلى</label>
                        <select id="add_assigned_to" name="assigned_to">
                            <option value="">تكليف تلقائي</option>
                            <?php foreach ($salesTeam as $member): ?>
                                <option value="<?php echo $member['id']; ?>" <?php echo $member['id'] == $_SESSION['user_id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($member['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="add_notes">ملاحظات</label>
                    <textarea id="add_notes" name="notes" rows="3"></textarea>
                </div>
                
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('addLeadModal')">إلغاء</button>
                    <button type="submit" class="btn btn-primary">إضافة العميل</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Lead Modal -->
    <div id="editLeadModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('editLeadModal')">&times;</span>
            <h2>تعديل بيانات العميل</h2>
            <form method="POST" id="editLeadForm">
                <input type="hidden" name="action" value="update_lead">
                <input type="hidden" name="id" id="edit_id">
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_name">الاسم الكامل</label>
                        <input type="text" id="edit_name" name="name" required>
                    </div>
                    <div class="form-group">
                        <label for="edit_company">اسم الشركة</label>
                        <input type="text" id="edit_company" name="company">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_email">البريد الإلكتروني</label>
                        <input type="email" id="edit_email" name="email">
                    </div>
                    <div class="form-group">
                        <label for="edit_phone">رقم الهاتف</label>
                        <input type="text" id="edit_phone" name="phone">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_position">المنصب</label>
                        <input type="text" id="edit_position" name="position">
                    </div>
                    <div class="form-group">
                        <label for="edit_source">مصدر العميل</label>
                        <select id="edit_source" name="source" required>
                            <option value="website">الموقع الإلكتروني</option>
                            <option value="social_media">وسائل التواصل الاجتماعي</option>
                            <option value="referral">إحالة</option>
                            <option value="cold_call">اتصال مباشر</option>
                            <option value="exhibition">معرض</option>
                            <option value="other">أخرى</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_status">الحالة</label>
                        <select id="edit_status" name="status" required>
                            <option value="new">جديد</option>
                            <option value="contacted">تم التواصل</option>
                            <option value="qualified">مؤهل</option>
                            <option value="proposal">عرض سعر</option>
                            <option value="negotiation">تفاوض</option>
                            <option value="won">تم الإغلاق</option>
                            <option value="lost">خسارة</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="edit_interest_level">مستوى الاهتمام</label>
                        <select id="edit_interest_level" name="interest_level" required>
                            <option value="low">منخفض</option>
                            <option value="medium">متوسط</option>
                            <option value="high">عالي</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_estimated_value">القيمة المقدرة (ريال)</label>
                       <input type="number" id="edit_estimated_value" name="estimated_value" step="0.01" min="0">
                   </div>
                   <div class="form-group">
                       <label for="edit_expected_close_date">تاريخ الإغلاق المتوقع</label>
                       <input type="date" id="edit_expected_close_date" name="expected_close_date">
                   </div>
               </div>
               
               <div class="form-group">
                   <label for="edit_assigned_to">مكلف إلى</label>
                   <select id="edit_assigned_to" name="assigned_to" required>
                       <?php foreach ($salesTeam as $member): ?>
                           <option value="<?php echo $member['id']; ?>">
                               <?php echo htmlspecialchars($member['name']); ?>
                           </option>
                       <?php endforeach; ?>
                   </select>
               </div>
               
               <div class="form-group">
                   <label for="edit_notes">ملاحظات</label>
                   <textarea id="edit_notes" name="notes" rows="3"></textarea>
               </div>
               
               <div class="form-actions">
                   <button type="button" class="btn btn-secondary" onclick="closeModal('editLeadModal')">إلغاء</button>
                   <button type="submit" class="btn btn-primary">حفظ التغييرات</button>
               </div>
           </form>
       </div>
   </div>

   <script src="assets/js/dashboard.js"></script>
   <script>
       // Lead management functions
       function editLead(lead) {
           document.getElementById('edit_id').value = lead.id;
           document.getElementById('edit_name').value = lead.name || '';
           document.getElementById('edit_company').value = lead.company || '';
           document.getElementById('edit_email').value = lead.email || '';
           document.getElementById('edit_phone').value = lead.phone || '';
           document.getElementById('edit_position').value = lead.position || '';
           document.getElementById('edit_source').value = lead.source;
           document.getElementById('edit_status').value = lead.status;
           document.getElementById('edit_interest_level').value = lead.interest_level;
           document.getElementById('edit_estimated_value').value = lead.estimated_value || '';
           document.getElementById('edit_expected_close_date').value = lead.expected_close_date || '';
           document.getElementById('edit_assigned_to').value = lead.assigned_to || '';
           document.getElementById('edit_notes').value = lead.notes || '';
           openModal('editLeadModal');
       }
       
       function deleteLead(id, name) {
           if (confirm(`هل تريد حذف العميل "${name}"؟\nهذا الإجراء لا يمكن التراجع عنه.`)) {
               const form = document.createElement('form');
               form.method = 'POST';
               form.innerHTML = `
                   <input type="hidden" name="action" value="delete_lead">
                   <input type="hidden" name="id" value="${id}">
               `;
               document.body.appendChild(form);
               form.submit();
           }
       }
       
       function updateLeadStatus(leadId, newStatus) {
           fetch(window.location.href, {
               method: 'POST',
               headers: {
                   'Content-Type': 'application/x-www-form-urlencoded',
               },
               body: `action=update_status&lead_id=${leadId}&new_status=${newStatus}`
           })
           .then(response => response.json())
           .then(data => {
               if (data.success) {
                   // تحديث لون الصف حسب الحالة الجديدة
                   const row = document.querySelector(`tr[data-status]`);
                   if (row) {
                       row.setAttribute('data-status', newStatus);
                   }
                   showAlert('تم تحديث حالة العميل بنجاح', 'success');
               } else {
                   showAlert('خطأ في تحديث الحالة', 'error');
               }
           })
           .catch(error => {
               console.error('Error:', error);
               showAlert('خطأ في الاتصال بالخادم', 'error');
           });
       }
       
       function viewLead(leadId) {
           // يمكن إضافة صفحة تفاصيل العميل أو نافذة منبثقة
           alert('عرض تفاصيل العميل - سيتم تطوير هذه الوظيفة قريباً');
       }
       
       // Filter functions
       function filterLeads() {
           const statusFilter = document.getElementById('statusFilter').value;
           const sourceFilter = document.getElementById('sourceFilter').value;
           const rows = document.querySelectorAll('.leads-table tbody tr');
           
           let visibleCount = 0;
           rows.forEach(row => {
               const status = row.getAttribute('data-status');
               const source = row.getAttribute('data-source');
               
               let showRow = true;
               
               if (statusFilter && status !== statusFilter) {
                   showRow = false;
               }
               
               if (sourceFilter && source !== sourceFilter) {
                   showRow = false;
               }
               
               row.style.display = showRow ? '' : 'none';
               if (showRow) visibleCount++;
           });
           
           // عرض رسالة إذا لم توجد نتائج
           updateFilterResults(visibleCount);
       }
       
       function updateFilterResults(count) {
           const tableContainer = document.querySelector('.leads-table-container');
           let noResultsMsg = tableContainer.querySelector('.no-filter-results');
           
           if (count === 0 && document.querySelectorAll('.leads-table tbody tr').length > 0) {
               if (!noResultsMsg) {
                   noResultsMsg = document.createElement('div');
                   noResultsMsg.className = 'no-filter-results';
                   noResultsMsg.innerHTML = `
                       <div style="text-align: center; padding: 40px; color: #666;">
                           <i class="fas fa-search" style="font-size: 3rem; margin-bottom: 15px; opacity: 0.3;"></i>
                           <h3>لا توجد نتائج</h3>
                           <p>لا يوجد عملاء يطابقون معايير البحث المحددة</p>
                           <button class="btn btn-secondary" onclick="clearFilters()">
                               <i class="fas fa-times"></i>
                               مسح الفلاتر
                           </button>
                       </div>
                   `;
                   tableContainer.appendChild(noResultsMsg);
               }
               noResultsMsg.style.display = 'block';
           } else if (noResultsMsg) {
               noResultsMsg.style.display = 'none';
           }
       }
       
       function clearFilters() {
           document.getElementById('statusFilter').value = '';
           document.getElementById('sourceFilter').value = '';
           filterLeads();
       }
       
       // Enhanced modal management
       window.openModal = function(modalId) {
           const modal = document.getElementById(modalId);
           if (modal) {
               modal.style.display = 'block';
               document.body.style.overflow = 'hidden';
               
               const modalContent = modal.querySelector('.modal-content');
               if (modalContent) {
                   modalContent.style.maxHeight = '85vh';
                   modalContent.style.margin = '2% auto';
                   modalContent.style.overflowY = 'auto';
               }
               
               const selects = modal.querySelectorAll('select');
               selects.forEach(select => {
                   select.style.position = 'relative';
                   select.style.zIndex = '10001';
               });
               
               setTimeout(() => {
                   const firstInput = modal.querySelector('input:not([type="hidden"]), select, textarea');
                   if (firstInput) {
                       firstInput.focus();
                   }
               }, 300);
           }
       };
       
       window.closeModal = function(modalId) {
           const modal = document.getElementById(modalId);
           if (modal) {
               modal.style.display = 'none';
               document.body.style.overflow = '';
               
               const form = modal.querySelector('form');
               if (form) {
                   form.reset();
                   form.querySelectorAll('.error-message').forEach(error => error.remove());
                   form.querySelectorAll('.error').forEach(field => field.classList.remove('error'));
               }
           }
       };
       
       // Alert function
       function showAlert(message, type = 'info') {
           const existingAlerts = document.querySelectorAll('.alert');
           existingAlerts.forEach(alert => alert.remove());
           
           const alertDiv = document.createElement('div');
           alertDiv.className = `alert alert-${type}`;
           
           const iconMap = {
               success: 'check-circle',
               error: 'exclamation-triangle',
               warning: 'exclamation-circle',
               info: 'info-circle'
           };
           
           alertDiv.innerHTML = `
               <i class="fas fa-${iconMap[type] || 'info-circle'}"></i>
               <span>${message}</span>
           `;
           
           const mainContent = document.querySelector('.dashboard-content');
           if (mainContent) {
               mainContent.insertBefore(alertDiv, mainContent.firstChild);
               
               setTimeout(() => {
                   if (alertDiv.parentNode) {
                       alertDiv.style.opacity = '0';
                       setTimeout(() => alertDiv.remove(), 300);
                   }
               }, 3000);
           }
       }
       
       // Close modal when clicking outside
       window.addEventListener('click', function(event) {
           if (event.target.classList.contains('modal')) {
               const modalId = event.target.id;
               if (modalId) {
                   closeModal(modalId);
               }
           }
       });
       
       // Auto-hide alerts
       setTimeout(function() {
           const alerts = document.querySelectorAll('.alert');
           alerts.forEach(alert => {
               alert.style.opacity = '0';
               setTimeout(() => alert.remove(), 300);
           });
       }, 5000);
       
       // Initialize default date
       document.addEventListener('DOMContentLoaded', function() {
           const nextMonth = new Date();
           nextMonth.setMonth(nextMonth.getMonth() + 1);
           const nextMonthString = nextMonth.toISOString().split('T')[0];
           
           const closeDateInput = document.getElementById('add_expected_close_date');
           if (closeDateInput) {
               closeDateInput.value = nextMonthString;
           }
       });
   </script>
   
   <style>
       /* إصلاحات النوافذ المنبثقة */
       .modal {
           z-index: 10000;
       }
       
       .modal-content {
           max-height: 85vh !important;
           margin: 2% auto !important;
           overflow-y: auto !important;
       }
       
       .modal select {
           position: relative !important;
           z-index: 10001 !important;
           background: white !important;
       }
       
       .leads-stats {
           display: grid;
           grid-template-columns: repeat(5, 1fr);
           gap: 20px;
           margin-bottom: 30px;
       }
       
       .leads-filters {
           display: flex;
           gap: 10px;
       }
       
       .leads-filters select {
           padding: 8px 12px;
           border: 1px solid var(--gray-300);
           border-radius: var(--border-radius);
           background: var(--white);
       }
       
       .leads-table-container {
           background: var(--white);
           border-radius: var(--border-radius);
           box-shadow: var(--shadow);
           overflow: hidden;
       }
       
       .leads-table {
           width: 100%;
           border-collapse: collapse;
       }
       
       .leads-table th,
       .leads-table td {
           padding: 12px;
           text-align: right;
           border-bottom: 1px solid var(--gray-200);
       }
       
       .leads-table th {
           background: var(--gray-100);
           font-weight: 600;
           color: var(--gray-700);
       }
       
       .leads-table tbody tr:hover {
           background: var(--gray-50);
       }
       
       .lead-info strong {
           display: block;
           color: var(--gray-800);
       }
       
       .lead-info small {
           color: var(--gray-500);
           font-size: 12px;
       }
       
       .contact-info div {
           font-size: 12px;
           color: var(--gray-600);
           margin-bottom: 3px;
       }
       
       .contact-info i {
           width: 12px;
           margin-left: 5px;
       }
       
       .source-badge, .interest-badge {
           padding: 3px 8px;
           border-radius: 12px;
           font-size: 11px;
           font-weight: 600;
           text-transform: uppercase;
       }
       
       /* Source badges */
       .source-website {
           background: rgba(25, 118, 210, 0.1);
           color: #1976d2;
       }
       
       .source-social_media {
           background: rgba(156, 39, 176, 0.1);
           color: #9c27b0;
       }
       
       .source-referral {
           background: rgba(67, 160, 71, 0.1);
           color: #43a047;
       }
       
       .source-cold_call {
           background: rgba(251, 140, 0, 0.1);
           color: #fb8c00;
       }
       
       .source-exhibition {
           background: rgba(229, 57, 53, 0.1);
           color: #e53935;
       }
       
       .source-other {
           background: rgba(158, 158, 158, 0.1);
           color: #9e9e9e;
       }
       
       /* Interest badges */
       .interest-low {
           background: rgba(158, 158, 158, 0.1);
           color: #9e9e9e;
       }
       
       .interest-medium {
           background: rgba(251, 140, 0, 0.1);
           color: #fb8c00;
       }
       
       .interest-high {
           background: rgba(229, 57, 53, 0.1);
           color: #e53935;
       }
       
       .status-select {
           padding: 4px 8px;
           border: 1px solid var(--gray-300);
           border-radius: 4px;
           font-size: 12px;
           background: white;
       }
       
       .currency {
           font-family: 'Roboto', monospace;
           text-align: left;
           font-weight: 500;
       }
       
       .no-leads {
           text-align: center;
           padding: 60px 20px;
           color: var(--gray-500);
       }
       
       .no-leads i {
           font-size: 4rem;
           margin-bottom: 20px;
           color: var(--gray-300);
       }
       
       .action-buttons {
           display: flex;
           gap: 5px;
       }
       
       /* Row highlighting based on status */
       tr[data-status="new"] {
           border-right: 3px solid #2196f3;
       }
       
       tr[data-status="qualified"] {
           border-right: 3px solid #ff9800;
       }
       
       tr[data-status="won"] {
           border-right: 3px solid #4caf50;
           background: rgba(76, 175, 80, 0.05);
       }
       
       tr[data-status="lost"] {
           border-right: 3px solid #f44336;
           background: rgba(244, 67, 54, 0.05);
       }
       
       @media (max-width: 1200px) {
           .leads-stats {
               grid-template-columns: repeat(3, 1fr);
           }
       }
       
       @media (max-width: 768px) {
           .leads-stats {
               grid-template-columns: 1fr;
           }
           
           .header-actions {
               flex-direction: column;
               gap: 15px;
           }
           
           .leads-filters {
               justify-content: center;
           }
           
           .leads-table {
               font-size: 12px;
           }
           
           .leads-table th,
           .leads-table td {
               padding: 8px 6px;
           }
           
           .action-buttons {
               flex-direction: column;
               gap: 3px;
           }
           
           .form-row {
               grid-template-columns: 1fr !important;
           }
           
           .modal-content {
               width: 95% !important;
               margin: 5% auto !important;
               padding: 20px 15px !important;
           }
       }
       
       /* Animation for new leads */
       .leads-table tbody tr {
           animation: fadeInUp 0.3s ease;
       }
       
       @keyframes fadeInUp {
           from {
               opacity: 0;
               transform: translateY(20px);
           }
           to {
               opacity: 1;
               transform: translateY(0);
           }
       }
   </style>
</body>
</html>