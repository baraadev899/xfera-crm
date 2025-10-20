<?php
session_start();

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    echo '<script>window.location.href = "index.php";</script>';
    exit();
}

// فحص الصلاحيات - المدير العام فقط
if ($_SESSION['user_role'] !== 'super_admin') {
    echo '<script>window.location.href = "dashboard.php?error=access_denied";</script>';
    exit();
}

require_once 'config/config.php';
require_once 'config/database.php';
require_once 'classes/User.php';

$message = '';
$messageType = '';
$database = new Database();
$db = $database->getConnection();

// معالجة الإجراءات
if ($_POST && isset($_POST['action'])) {
    switch ($_POST['action']) {
        case 'update_company_settings':
            try {
                $settings = [
                    'company_name' => $_POST['company_name'],
                    'company_email' => $_POST['company_email'],
                    'company_phone' => $_POST['company_phone'],
                    'company_address' => $_POST['company_address'],
                    'company_website' => $_POST['company_website'],
                    'company_description' => $_POST['company_description']
                ];
                
                foreach ($settings as $key => $value) {
                    $stmt = $db->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = ?");
                    $stmt->execute([$value, $key]);
                }
                
                $message = 'تم تحديث إعدادات الشركة بنجاح';
                $messageType = 'success';
                
                // تسجيل النشاط
                $userObj = new User($db);
                $userObj->logActivity($_SESSION['user_id'], 'settings_updated', 'تم تحديث إعدادات الشركة');
                
            } catch (Exception $e) {
                $message = 'خطأ: ' . $e->getMessage();
                $messageType = 'error';
            }
            break;
            
        case 'update_system_settings':
            try {
                $settings = [
                    'working_hours_start' => $_POST['working_hours_start'],
                    'working_hours_end' => $_POST['working_hours_end'],
                    'currency' => $_POST['currency'],
                    'timezone' => $_POST['timezone'],
                    'date_format' => $_POST['date_format'],
                    'language' => $_POST['language'],
                    'max_file_size' => $_POST['max_file_size'],
                    'session_timeout' => $_POST['session_timeout']
                ];
                
                foreach ($settings as $key => $value) {
                    $stmt = $db->prepare("
                        INSERT INTO settings (setting_key, setting_value, setting_type) 
                        VALUES (?, ?, 'string') 
                        ON DUPLICATE KEY UPDATE setting_value = ?
                    ");
                    $stmt->execute([$key, $value, $value]);
                }
                
                $message = 'تم تحديث إعدادات النظام بنجاح';
                $messageType = 'success';
                
                // تسجيل النشاط
                $userObj = new User($db);
                $userObj->logActivity($_SESSION['user_id'], 'settings_updated', 'تم تحديث إعدادات النظام');
                
            } catch (Exception $e) {
                $message = 'خطأ: ' . $e->getMessage();
                $messageType = 'error';
            }
            break;
            
        case 'update_notification_settings':
            try {
                $settings = [
                    'email_notifications' => isset($_POST['email_notifications']) ? 'true' : 'false',
                    'sms_notifications' => isset($_POST['sms_notifications']) ? 'true' : 'false',
                    'push_notifications' => isset($_POST['push_notifications']) ? 'true' : 'false',
                    'notification_frequency' => $_POST['notification_frequency'],
                    'smtp_host' => $_POST['smtp_host'],
                    'smtp_port' => $_POST['smtp_port'],
                    'smtp_username' => $_POST['smtp_username'],
                    'smtp_from_email' => $_POST['smtp_from_email'],
                    'smtp_from_name' => $_POST['smtp_from_name']
                ];
                
                // تشفير كلمة مرور SMTP إذا تم إدخالها
                if (!empty($_POST['smtp_password'])) {
                    $settings['smtp_password'] = base64_encode($_POST['smtp_password']);
                }
                
                foreach ($settings as $key => $value) {
                    $stmt = $db->prepare("
                        INSERT INTO settings (setting_key, setting_value, setting_type) 
                        VALUES (?, ?, 'string') 
                        ON DUPLICATE KEY UPDATE setting_value = ?
                    ");
                    $stmt->execute([$key, $value, $value]);
                }
                
                $message = 'تم تحديث إعدادات الإشعارات بنجاح';
                $messageType = 'success';
                
                // تسجيل النشاط
                $userObj = new User($db);
                $userObj->logActivity($_SESSION['user_id'], 'settings_updated', 'تم تحديث إعدادات الإشعارات');
                
            } catch (Exception $e) {
                $message = 'خطأ: ' . $e->getMessage();
                $messageType = 'error';
            }
            break;
            
        case 'update_security_settings':
            try {
                $settings = [
                    'password_min_length' => $_POST['password_min_length'],
                    'password_require_special' => isset($_POST['password_require_special']) ? 'true' : 'false',
                    'password_require_numbers' => isset($_POST['password_require_numbers']) ? 'true' : 'false',
                    'password_require_uppercase' => isset($_POST['password_require_uppercase']) ? 'true' : 'false',
                    'login_attempts_limit' => $_POST['login_attempts_limit'],
                    'login_lockout_duration' => $_POST['login_lockout_duration'],
                    'two_factor_auth' => isset($_POST['two_factor_auth']) ? 'true' : 'false',
                    'auto_logout_time' => $_POST['auto_logout_time']
                ];
                
                foreach ($settings as $key => $value) {
                    $stmt = $db->prepare("
                        INSERT INTO settings (setting_key, setting_value, setting_type) 
                        VALUES (?, ?, 'string') 
                        ON DUPLICATE KEY UPDATE setting_value = ?
                    ");
                    $stmt->execute([$key, $value, $value]);
                }
                
                $message = 'تم تحديث إعدادات الأمان بنجاح';
                $messageType = 'success';
                
                // تسجيل النشاط
                $userObj = new User($db);
                $userObj->logActivity($_SESSION['user_id'], 'settings_updated', 'تم تحديث إعدادات الأمان');
                
            } catch (Exception $e) {
                $message = 'خطأ: ' . $e->getMessage();
                $messageType = 'error';
            }
            break;
            
        case 'backup_database':
            try {
                $backupDir = 'backups/';
                if (!file_exists($backupDir)) {
                    mkdir($backupDir, 0777, true);
                }
                
                $filename = 'backup_' . date('Y-m-d_H-i-s') . '.sql';
                $filepath = $backupDir . $filename;
                
                // تصدير قاعدة البيانات
                $command = "mysqldump --user=" . DB_USER . " --password=" . DB_PASS . " --host=" . DB_HOST . " " . DB_NAME . " > " . $filepath;
                exec($command, $output, $return_var);
                
                if ($return_var == 0) {
                    $message = 'تم إنشاء نسخة احتياطية بنجاح: ' . $filename;
                    $messageType = 'success';
                } else {
                    $message = 'فشل في إنشاء النسخة الاحتياطية';
                    $messageType = 'error';
                }
                
                // تسجيل النشاط
                $userObj = new User($db);
                $userObj->logActivity($_SESSION['user_id'], 'backup_created', 'تم إنشاء نسخة احتياطية من قاعدة البيانات');
                
            } catch (Exception $e) {
                $message = 'خطأ: ' . $e->getMessage();
                $messageType = 'error';
            }
            break;
            
        case 'clear_logs':
            try {
                $days = (int)$_POST['days_to_keep'];
                $stmt = $db->prepare("DELETE FROM audit_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)");
                $stmt->execute([$days]);
                
                $deletedRows = $stmt->rowCount();
                $message = "تم حذف {$deletedRows} سجل من سجلات النظام";
                $messageType = 'success';
                
                // تسجيل النشاط
                $userObj = new User($db);
                $userObj->logActivity($_SESSION['user_id'], 'logs_cleared', "تم حذف سجلات النظام أقدم من {$days} يوم");
                
            } catch (Exception $e) {
                $message = 'خطأ: ' . $e->getMessage();
                $messageType = 'error';
            }
            break;
            
        case 'toggle_maintenance':
            try {
                $maintenance = isset($_POST['maintenance_mode']) ? 'true' : 'false';
                $stmt = $db->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = 'system_maintenance'");
                $stmt->execute([$maintenance]);
                
                $message = $maintenance == 'true' ? 'تم تفعيل وضع الصيانة' : 'تم إلغاء وضع الصيانة';
                $messageType = 'success';
                
                // تسجيل النشاط
                $userObj = new User($db);
                $userObj->logActivity($_SESSION['user_id'], 'maintenance_toggled', $message);
                
            } catch (Exception $e) {
                $message = 'خطأ: ' . $e->getMessage();
                $messageType = 'error';
            }
            break;
    }
}

// جلب الإعدادات الحالية
try {
    $stmt = $db->query("SELECT setting_key, setting_value FROM settings");
    $settings = [];
    while ($row = $stmt->fetch()) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
    
    // جلب إحصائيات النظام
    $systemStats = [];
    
    // حجم قاعدة البيانات
    $stmt = $db->query("
        SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 1) AS db_size 
        FROM information_schema.tables 
        WHERE table_schema = '" . DB_NAME . "'
    ");
    $systemStats['db_size'] = $stmt->fetchColumn() . ' MB';
    
    // عدد السجلات
    $stmt = $db->query("SELECT COUNT(*) FROM audit_logs");
    $systemStats['log_count'] = $stmt->fetchColumn();
    
    // عدد المستخدمين النشطين
    $stmt = $db->query("SELECT COUNT(*) FROM users WHERE status = 'active'");
    $systemStats['active_users'] = $stmt->fetchColumn();
    
    // آخر نسخة احتياطية
    $backupDir = 'backups/';
    $systemStats['last_backup'] = 'لا توجد نسخ احتياطية';
    if (file_exists($backupDir)) {
        $files = glob($backupDir . 'backup_*.sql');
        if (!empty($files)) {
            $latestFile = max($files);
            $systemStats['last_backup'] = date('Y-m-d H:i:s', filemtime($latestFile));
        }
    }
    
} catch (Exception $e) {
    $settings = [];
    $systemStats = [];
    $message = 'خطأ في جلب الإعدادات: ' . $e->getMessage();
    $messageType = 'error';
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إعدادات النظام - Xfera Media</title>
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
                    <h1><i class="fas fa-cog"></i> إعدادات النظام</h1>
                    <div class="header-actions">
                        <div class="system-status">
                            <span class="status-indicator <?php echo ($settings['system_maintenance'] ?? 'false') == 'true' ? 'maintenance' : 'online'; ?>">
                                <i class="fas fa-<?php echo ($settings['system_maintenance'] ?? 'false') == 'true' ? 'tools' : 'check-circle'; ?>"></i>
                                <?php echo ($settings['system_maintenance'] ?? 'false') == 'true' ? 'وضع الصيانة' : 'النظام متاح'; ?>
                            </span>
                        </div>
                    </div>
                </div>

                <!-- System Overview -->
                <div class="system-overview">
                    <div class="overview-card">
                        <div class="overview-icon">
                            <i class="fas fa-database"></i>
                        </div>
                        <div class="overview-content">
                            <h3><?php echo $systemStats['db_size'] ?? '0 MB'; ?></h3>
                            <p>حجم قاعدة البيانات</p>
                        </div>
                    </div>
                    
                    <div class="overview-card">
                        <div class="overview-icon">
                            <i class="fas fa-history"></i>
                        </div>
                        <div class="overview-content">
                            <h3><?php echo number_format($systemStats['log_count'] ?? 0); ?></h3>
                            <p>سجلات النظام</p>
                        </div>
                    </div>
                    
                    <div class="overview-card">
                        <div class="overview-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="overview-content">
                            <h3><?php echo number_format($systemStats['active_users'] ?? 0); ?></h3>
                            <p>المستخدمين النشطين</p>
                        </div>
                    </div>
                    
                    <div class="overview-card">
                        <div class="overview-icon">
                            <i class="fas fa-shield-alt"></i>
                        </div>
                        <div class="overview-content">
                            <h3><?php echo $systemStats['last_backup'] ?? 'غير متاح'; ?></h3>
                            <p>آخر نسخة احتياطية</p>
                        </div>
                    </div>
                </div>

                <!-- Settings Tabs -->
                <div class="settings-container">
                    <div class="settings-tabs">
                        <button class="tab-button active" onclick="openTab(event, 'company-settings')">
                            <i class="fas fa-building"></i>
                            إعدادات الشركة
                        </button>
                        <button class="tab-button" onclick="openTab(event, 'system-settings')">
                            <i class="fas fa-cogs"></i>
                            إعدادات النظام
                        </button>
                        <button class="tab-button" onclick="openTab(event, 'notification-settings')">
                            <i class="fas fa-bell"></i>
                            الإشعارات
                        </button>
                        <button class="tab-button" onclick="openTab(event, 'security-settings')">
                            <i class="fas fa-shield-alt"></i>
                            الأمان
                        </button>
                        <button class="tab-button" onclick="openTab(event, 'maintenance-settings')">
                            <i class="fas fa-tools"></i>
                            الصيانة
                        </button>
                    </div>

                    <!-- Company Settings Tab -->
                    <div id="company-settings" class="tab-content active">
                        <div class="settings-section">
                            <h3><i class="fas fa-building"></i> معلومات الشركة</h3>
                            <form method="POST" class="settings-form">
                                <input type="hidden" name="action" value="update_company_settings">
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="company_name">اسم الشركة</label>
                                        <input type="text" id="company_name" name="company_name" 
                                               value="<?php echo htmlspecialchars($settings['company_name'] ?? 'Xfera Media'); ?>" required>
                                    </div>
                                    <div class="form-group">
                                        <label for="company_email">البريد الإلكتروني</label>
                                        <input type="email" id="company_email" name="company_email" 
                                               value="<?php echo htmlspecialchars($settings['company_email'] ?? 'info@xferamedia.com'); ?>">
                                    </div>
                                </div>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="company_phone">رقم الهاتف</label>
                                        <input type="text" id="company_phone" name="company_phone" 
                                               value="<?php echo htmlspecialchars($settings['company_phone'] ?? '+966 11 123 4567'); ?>">
                                    </div>
                                    <div class="form-group">
                                        <label for="company_website">الموقع الإلكتروني</label>
                                        <input type="url" id="company_website" name="company_website" 
                                               value="<?php echo htmlspecialchars($settings['company_website'] ?? 'https://xferamedia.com'); ?>">
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <label for="company_address">العنوان</label>
                                    <input type="text" id="company_address" name="company_address" 
                                           value="<?php echo htmlspecialchars($settings['company_address'] ?? 'الرياض، المملكة العربية السعودية'); ?>">
                                </div>
                                
                                <div class="form-group">
                                    <label for="company_description">وصف الشركة</label>
                                    <textarea id="company_description" name="company_description" rows="3"><?php echo htmlspecialchars($settings['company_description'] ?? 'شركة رائدة في مجال التقنية والإعلام'); ?></textarea>
                                </div>
                                
                                <div class="form-actions">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-save"></i>
                                        حفظ إعدادات الشركة
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- System Settings Tab -->
                    <div id="system-settings" class="tab-content">
                        <div class="settings-section">
                            <h3><i class="fas fa-cogs"></i> إعدادات النظام العامة</h3>
                            <form method="POST" class="settings-form">
                                <input type="hidden" name="action" value="update_system_settings">
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="working_hours_start">بداية الدوام</label>
                                        <input type="time" id="working_hours_start" name="working_hours_start" 
                                               value="<?php echo htmlspecialchars($settings['working_hours_start'] ?? '08:00'); ?>">
                                    </div>
                                    <div class="form-group">
                                        <label for="working_hours_end">نهاية الدوام</label>
                                        <input type="time" id="working_hours_end" name="working_hours_end" 
                                               value="<?php echo htmlspecialchars($settings['working_hours_end'] ?? '17:00'); ?>">
                                    </div>
                                </div>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="currency">العملة</label>
                                        <select id="currency" name="currency">
                                            <option value="SAR" <?php echo ($settings['currency'] ?? 'SAR') == 'SAR' ? 'selected' : ''; ?>>ريال سعودي (SAR)</option>
                                            <option value="USD" <?php echo ($settings['currency'] ?? '') == 'USD' ? 'selected' : ''; ?>>دولار أمريكي (USD)</option>
                                            <option value="EUR" <?php echo ($settings['currency'] ?? '') == 'EUR' ? 'selected' : ''; ?>>يورو (EUR)</option>
                                            <option value="AED" <?php echo ($settings['currency'] ?? '') == 'AED' ? 'selected' : ''; ?>>درهم إماراتي (AED)</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label for="timezone">المنطقة الزمنية</label>
                                        <select id="timezone" name="timezone">
                                            <option value="Asia/Riyadh" <?php echo ($settings['timezone'] ?? 'Asia/Riyadh') == 'Asia/Riyadh' ? 'selected' : ''; ?>>الرياض</option>
                                            <option value="Asia/Dubai" <?php echo ($settings['timezone'] ?? '') == 'Asia/Dubai' ? 'selected' : ''; ?>>دبي</option>
                                            <option value="Asia/Kuwait" <?php echo ($settings['timezone'] ?? '') == 'Asia/Kuwait' ? 'selected' : ''; ?>>الكويت</option>
                                            <option value="UTC" <?php echo ($settings['timezone'] ?? '') == 'UTC' ? 'selected' : ''; ?>>UTC</option>
                                        </select>
                                    </div>
                                </div>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="date_format">تنسيق التاريخ</label>
                                        <select id="date_format" name="date_format">
                                            <option value="Y-m-d" <?php echo ($settings['date_format'] ?? 'Y-m-d') == 'Y-m-d' ? 'selected' : ''; ?>>YYYY-MM-DD</option>
                                            <option value="d/m/Y" <?php echo ($settings['date_format'] ?? '') == 'd/m/Y' ? 'selected' : ''; ?>>DD/MM/YYYY</option>
                                            <option value="m/d/Y" <?php echo ($settings['date_format'] ?? '') == 'm/d/Y' ? 'selected' : ''; ?>>MM/DD/YYYY</option>
                                            <option value="d-m-Y" <?php echo ($settings['date_format'] ?? '') == 'd-m-Y' ? 'selected' : ''; ?>>DD-MM-YYYY</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label for="language">اللغة</label>
                                        <select id="language" name="language">
                                            <option value="ar" <?php echo ($settings['language'] ?? 'ar') == 'ar' ? 'selected' : ''; ?>>العربية</option>
                                            <option value="en" <?php echo ($settings['language'] ?? '') == 'en' ? 'selected' : ''; ?>>English</option>
                                        </select>
                                    </div>
                                </div>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="max_file_size">الحد الأقصى لحجم الملف (MB)</label>
                                        <input type="number" id="max_file_size" name="max_file_size" min="1" max="100"
                                               value="<?php echo htmlspecialchars($settings['max_file_size'] ?? '10'); ?>">
                                    </div>
                                    <div class="form-group">
                                        <label for="session_timeout">مهلة انتهاء الجلسة (دقيقة)</label>
                                        <input type="number" id="session_timeout" name="session_timeout" min="15" max="1440"
                                               value="<?php echo htmlspecialchars($settings['session_timeout'] ?? '60'); ?>">
                                    </div>
                                </div>
                                
                                <div class="form-actions">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-save"></i>
                                        حفظ إعدادات النظام
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Notification Settings Tab -->
                    <div id="notification-settings" class="tab-content">
                        <div class="settings-section">
                            <h3><i class="fas fa-bell"></i> إعدادات الإشعارات</h3>
                            <form method="POST" class="settings-form">
                                <input type="hidden" name="action" value="update_notification_settings">
                                
                                <div class="notification-types">
                                    <h4>أنواع الإشعارات</h4>
                                    <div class="checkbox-group">
                                        <label class="checkbox-label">
                                            <input type="checkbox" name="email_notifications" 
                                                   <?php echo ($settings['email_notifications'] ?? 'true') == 'true' ? 'checked' : ''; ?>>
                                            <span class="checkmark"></span>
                                            إشعارات البريد الإلكتروني
                                        </label>
                                        
                                        <label class="checkbox-label">
                                            <input type="checkbox" name="sms_notifications" 
                                                   <?php echo ($settings['sms_notifications'] ?? 'false') == 'true' ? 'checked' : ''; ?>>
                                            <span class="checkmark"></span>
                                            إشعارات الرسائل النصية
                                        </label>
                                        
                                        <label class="checkbox-label">
                                            <input type="checkbox" name="push_notifications" 
                                                   <?php echo ($settings['push_notifications'] ?? 'true') == 'true' ? 'checked' : ''; ?>>
                                            <span class="checkmark"></span>
                                            الإشعارات المنبثقة
                                        </label>
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <label for="notification_frequency">تكرار الإشعارات</label>
                                    <select id="notification_frequency" name="notification_frequency">
                                        <option value="immediate" <?php echo ($settings['notification_frequency'] ?? 'immediate') == 'immediate' ? 'selected' : ''; ?>>فوري</option>
                                        <option value="hourly" <?php echo ($settings['notification_frequency'] ?? '') == 'hourly' ? 'selected' : ''; ?>>كل ساعة</option>
                                        <option value="daily" <?php echo ($settings['notification_frequency'] ?? '') == 'daily' ? 'selected' : ''; ?>>يومي</option>
                                        <option value="weekly" <?php echo ($settings['notification_frequency'] ?? '') == 'weekly' ? 'selected' : ''; ?>>أسبوعي</option>
                                    </select>
                                </div>
                                
                                <h4>إعدادات البريد الإلكتروني (SMTP)</h4>
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="smtp_host">خادم SMTP</label>
                                        <input type="text" id="smtp_host" name="smtp_host" 
                                               value="<?php echo htmlspecialchars($settings['smtp_host'] ?? 'smtp.gmail.com'); ?>">
                                    </div>
                                    <div class="form-group">
                                        <label for="smtp_port">منفذ SMTP</label>
                                        <input type="number" id="smtp_port" name="smtp_port" 
                                               value="<?php echo htmlspecialchars($settings['smtp_port'] ?? '587'); ?>">
                                    </div>
                                </div>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="smtp_username">اسم المستخدم</label>
                                        <input type="text" id="smtp_username" name="smtp_username" 
                                               value="<?php echo htmlspecialchars($settings['smtp_username'] ?? ''); ?>">
                                    </div>
                                    <div class="form-group">
                                        <label for="smtp_password">كلمة المرور</label>
                                        <input type="password" id="smtp_password" name="smtp_password" 
                                               placeholder="اتركه فارغاً للإبقاء على كلمة المرور الحالية">
                                    </div>
                                </div>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="smtp_from_email">البريد المرسل</label>
                                        <input type="email" id="smtp_from_email" name="smtp_from_email" 
                                               value="<?php echo htmlspecialchars($settings['smtp_from_email'] ?? 'noreply@xferamedia.com'); ?>">
                                    </div>
                                    <div class="form-group">
                                        <label for="smtp_from_name">اسم المرسل</label>
                                        <input type="text" id="smtp_from_name" name="smtp_from_name" 
                                               value="<?php echo htmlspecialchars($settings['smtp_from_name'] ?? 'Xfera Media System'); ?>">
                                    </div>
                                </div>
                                
                                <div class="form-actions">
                                    <button type="button" class="btn btn-secondary" onclick="testEmailSettings()">
                                        <i class="fas fa-paper-plane"></i>
                                        اختبار البريد الإلكتروني
                                    </button>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-save"></i>
                                        حفظ إعدادات الإشعارات
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Security Settings Tab -->
                    <div id="security-settings" class="tab-content">
                        <div class="settings-section">
                            <h3><i class="fas fa-shield-alt"></i> إعدادات الأمان</h3>
                            <form method="POST" class="settings-form">
                                <input type="hidden" name="action" value="update_security_settings">
                                
                                <h4>متطلبات كلمة المرور</h4>
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="password_min_length">الحد الأدنى لطول كلمة المرور</label>
                                        <input type="number" id="password_min_length" name="password_min_length" 
                                               min="6" max="20" value="<?php echo htmlspecialchars($settings['password_min_length'] ?? '8'); ?>">
                                    </div>
                                    <div class="form-group">
                                        <label for="login_attempts_limit">عدد محاولات تسجيل الدخول المسموحة</label>
                                        <input type="number" id="login_attempts_limit" name="login_attempts_limit" 
                                               min="3" max="10" value="<?php echo htmlspecialchars($settings['login_attempts_limit'] ?? '5'); ?>">
                                    </div>
                                </div>
                                
                                <div class="security-options">
                                    <label class="checkbox-label">
                                        <input type="checkbox" name="password_require_special" 
                                               <?php echo ($settings['password_require_special'] ?? 'false') == 'true' ? 'checked' : ''; ?>>
                                        <span class="checkmark"></span>
                                        تتطلب رموز خاصة (!@#$%^&*)
                                    </label>
                                    
                                    <label class="checkbox-label">
                                        <input type="checkbox" name="password_require_numbers" 
                                               <?php echo ($settings['password_require_numbers'] ?? 'true') == 'true' ? 'checked' : ''; ?>>
                                        <span class="checkmark"></span>
                                        تتطلب أرقام
                                    </label>
                                    
                                    <label class="checkbox-label">
                                        <input type="checkbox" name="password_require_uppercase" 
                                               <?php echo ($settings['password_require_uppercase'] ?? 'false') == 'true' ? 'checked' : ''; ?>>
                                        <span class="checkmark"></span>
                                        تتطلب أحرف كبيرة
                                    </label>
                                    
                                    <label class="checkbox-label">
                                        <input type="checkbox" name="two_factor_auth" 
                                               <?php echo ($settings['two_factor_auth'] ?? 'false') == 'true' ? 'checked' : ''; ?>>
                                        <span class="checkmark"></span>
                                        تفعيل المصادقة الثنائية
                                    </label>
                                </div>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="login_lockout_duration">مدة القفل بعد المحاولات الفاشلة (دقيقة)</label>
                                        <input type="number" id="login_lockout_duration" name="login_lockout_duration" 
                                               min="5" max="60" value="<?php echo htmlspecialchars($settings['login_lockout_duration'] ?? '15'); ?>">
                                    </div>
                                    <div class="form-group">
                                        <label for="auto_logout_time">تسجيل خروج تلقائي بعد عدم النشاط (دقيقة)</label>
                                        <input type="number" id="auto_logout_time" name="auto_logout_time" 
                                               min="10" max="480" value="<?php echo htmlspecialchars($settings['auto_logout_time'] ?? '120'); ?>">
                                    </div>
                                </div>
                                
                                <div class="form-actions">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-save"></i>
                                        حفظ إعدادات الأمان
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Maintenance Settings Tab -->
                    <div id="maintenance-settings" class="tab-content">
                        <div class="settings-section">
                            <h3><i class="fas fa-tools"></i> أدوات الصيانة</h3>
                            
                            <!-- Maintenance Mode -->
                            <div class="maintenance-section">
                                <h4>وضع الصيانة</h4>
                                <form method="POST" class="settings-form">
                                    <input type="hidden" name="action" value="toggle_maintenance">
                                    <div class="maintenance-toggle">
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="maintenance_mode" 
                                                   <?php echo ($settings['system_maintenance'] ?? 'false') == 'true' ? 'checked' : ''; ?>
                                                   onchange="this.form.submit()">
                                            <span class="toggle-slider"></span>
                                        </label>
                                        <div class="toggle-info">
                                            <strong>تفعيل وضع الصيانة</strong>
                                            <p>سيمنع هذا جميع المستخدمين من الوصول للنظام باستثناء المدير العام</p>
                                        </div>
                                    </div>
                                </form>
                            </div>
                            
                            <!-- Database Backup -->
                            <div class="maintenance-section">
                                <h4>النسخ الاحتياطية</h4>
                                <div class="backup-controls">
                                    <form method="POST" class="inline-form">
                                        <input type="hidden" name="action" value="backup_database">
                                        <button type="submit" class="btn btn-success" onclick="return confirm('هل تريد إنشاء نسخة احتياطية الآن؟')">
                                            <i class="fas fa-download"></i>
                                            إنشاء نسخة احتياطية
                                        </button>
                                    </form>
                                    
                                    <div class="backup-info">
                                        <p><strong>آخر نسخة احتياطية:</strong> <?php echo $systemStats['last_backup']; ?></p>
                                        <p><small>يُنصح بإنشاء نسخة احتياطية قبل أي تحديثات مهمة</small></p>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Clear Logs -->
                            <div class="maintenance-section">
                                <h4>تنظيف سجلات النظام</h4>
                                <form method="POST" class="settings-form">
                                    <input type="hidden" name="action" value="clear_logs">
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label for="days_to_keep">الاحتفاظ بسجلات آخر (يوم)</label>
                                            <select id="days_to_keep" name="days_to_keep">
                                                <option value="30">30 يوم</option>
                                                <option value="60">60 يوم</option>
                                                <option value="90" selected>90 يوم</option>
                                                <option value="180">180 يوم</option>
                                                <option value="365">سنة كاملة</option>
                                            </select>
                                        </div>
                                        <div class="form-group">
                                            <label>&nbsp;</label>
                                            <button type="submit" class="btn btn-warning" onclick="return confirm('هل تريد حذف السجلات القديمة؟ هذا الإجراء لا يمكن التراجع عنه.')">
                                                <i class="fas fa-trash"></i>
                                                تنظيف السجلات
                                            </button>
                                        </div>
                                    </div>
                                    <p class="log-info">
                                        <i class="fas fa-info-circle"></i>
                                        العدد الحالي للسجلات: <?php echo number_format($systemStats['log_count']); ?>
                                    </p>
                                </form>
                            </div>
                            
                            <!-- System Information -->
                            <div class="maintenance-section">
                                <h4>معلومات النظام</h4>
                                <div class="system-info">
                                    <div class="info-grid">
                                        <div class="info-item">
                                            <label>إصدار PHP:</label>
                                            <span><?php echo PHP_VERSION; ?></span>
                                        </div>
                                        <div class="info-item">
                                            <label>نوع الخادم:</label>
                                            <span><?php echo $_SERVER['SERVER_SOFTWARE'] ?? 'غير محدد'; ?></span>
                                        </div>
                                        <div class="info-item">
                                            <label>المساحة المتاحة:</label>
                                            <span><?php echo round(disk_free_space('.') / 1024 / 1024 / 1024, 2); ?> GB</span>
                                        </div>
                                        <div class="info-item">
                                            <label>الذاكرة المحدودة:</label>
                                            <span><?php echo ini_get('memory_limit'); ?></span>
                                        </div>
                                        <div class="info-item">
                                            <label>الحد الأقصى لرفع الملفات:</label>
                                            <span><?php echo ini_get('upload_max_filesize'); ?></span>
                                        </div>
                                        <div class="info-item">
                                            <label>مهلة تنفيذ السكريبت:</label>
                                            <span><?php echo ini_get('max_execution_time'); ?> ثانية</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script src="assets/js/dashboard.js"></script>
    <script>
        // Tab functionality
        function openTab(evt, tabName) {
            var i, tabcontent, tabbuttons;
            
            // Hide all tab contents
            tabcontent = document.getElementsByClassName("tab-content");
            for (i = 0; i < tabcontent.length; i++) {
                tabcontent[i].classList.remove("active");
            }
            
            // Remove active class from all tab buttons
            tabbuttons = document.getElementsByClassName("tab-button");
            for (i = 0; i < tabbuttons.length; i++) {
                tabbuttons[i].classList.remove("active");
            }
            
            // Show the selected tab content and mark button as active
            document.getElementById(tabName).classList.add("active");
            evt.currentTarget.classList.add("active");
            
            // Save active tab to localStorage
            localStorage.setItem('activeSettingsTab', tabName);
        }
        
        // Restore active tab on page load
        document.addEventListener('DOMContentLoaded', function() {
            const activeTab = localStorage.getItem('activeSettingsTab');
            if (activeTab) {
                const tabButton = document.querySelector(`[onclick*="${activeTab}"]`);
                if (tabButton) {
                    tabButton.click();
                }
            }
        });
        
        // Test email settings
        function testEmailSettings() {
            const formData = new FormData();
            formData.append('action', 'test_email');
            formData.append('smtp_host', document.getElementById('smtp_host').value);
            formData.append('smtp_port', document.getElementById('smtp_port').value);
            formData.append('smtp_username', document.getElementById('smtp_username').value);
            formData.append('smtp_password', document.getElementById('smtp_password').value);
            formData.append('smtp_from_email', document.getElementById('smtp_from_email').value);
            
            fetch('test-email.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showAlert('تم إرسال بريد اختبار بنجاح!', 'success');
                } else {
                    showAlert('فشل في إرسال البريد: ' + data.message, 'error');
                }
            })
            .catch(error => {
                showAlert('خطأ في الاتصال', 'error');
            });
        }
        
        // Form validation
        document.querySelectorAll('.settings-form').forEach(form => {
            form.addEventListener('submit', function(e) {
                const requiredFields = this.querySelectorAll('[required]');
                let isValid = true;
                
                requiredFields.forEach(field => {
                    if (!field.value.trim()) {
                        field.style.borderColor = '#f44336';
                        isValid = false;
                    } else {
                        field.style.borderColor = '#4caf50';
                    }
                });
                
                if (!isValid) {
                    e.preventDefault();
                    showAlert('يرجى ملء جميع الحقول المطلوبة', 'error');
                }
            });
        });
        
        // Enhanced alert function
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
                }, 5000);
            }
        }
        
        // Auto-hide alerts
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 300);
            });
        }, 5000);
        
        // Real-time validation for specific fields
        document.getElementById('company_email')?.addEventListener('input', function() {
            const email = this.value;
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            
            if (email && !emailRegex.test(email)) {
                this.style.borderColor = '#f44336';
            } else {
                this.style.borderColor = '#4caf50';
            }
        });
        
        document.getElementById('company_website')?.addEventListener('input', function() {
            const url = this.value;
            const urlRegex = /^https?:\/\/.+/;
            
            if (url && !urlRegex.test(url)) {
                this.style.borderColor = '#f44336';
            } else {
                this.style.borderColor = '#4caf50';
            }
        });
        
        // Password strength indicator for SMTP password
        document.getElementById('smtp_password')?.addEventListener('input', function() {
            const password = this.value;
            if (password.length > 0 && password.length < 8) {
                this.style.borderColor = '#ff9800';
            } else if (password.length >= 8) {
                this.style.borderColor = '#4caf50';
            } else {
                this.style.borderColor = '';
            }
        });
        
        console.log('✅ Settings page loaded successfully');
    </script>
    
    <style>
        .system-overview {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .overview-card {
            background: var(--white);
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            padding: 25px;
            display: flex;
            align-items: center;
            gap: 20px;
            transition: var(--transition);
        }
        
        .overview-card:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-lg);
        }
        
        .overview-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary-color), var(--primary-light));
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-size: 1.5rem;
            box-shadow: 0 8px 25px rgba(229, 57, 53, 0.3);
        }
        
        .overview-content h3 {
            margin: 0 0 5px 0;
            color: var(--gray-800);
            font-weight: 700;
            font-size: 1.3rem;
        }
        
        .overview-content p {
            margin: 0;
            color: var(--gray-600);
            font-size: 14px;
        }
        
        .status-indicator {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 600;
        }
        
        .status-indicator.online {
            background: rgba(76, 175, 80, 0.1);
            color: var(--success-color);
            border: 1px solid rgba(76, 175, 80, 0.2);
        }
        
        .status-indicator.maintenance {
            background: rgba(251, 140, 0, 0.1);
            color: var(--warning-color);
            border: 1px solid rgba(251, 140, 0, 0.2);
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(251, 140, 0, 0.4); }
            70% { box-shadow: 0 0 0 10px rgba(251, 140, 0, 0); }
            100% { box-shadow: 0 0 0 0 rgba(251, 140, 0, 0); }
        }
        
        .settings-container {
            background: var(--white);
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            overflow: hidden;
        }
        
        .settings-tabs {
            display: flex;
            background: var(--gray-100);
            border-bottom: 1px solid var(--gray-200);
            overflow-x: auto;
        }
        
        .tab-button {
            background: none;
            border: none;
            padding: 20px 25px;
            cursor: pointer;
            transition: var(--transition);
            color: var(--gray-600);
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 10px;
            white-space: nowrap;
            border-bottom: 3px solid transparent;
        }
        
        .tab-button:hover {
            background: var(--gray-200);
            color: var(--primary-color);
        }
        
        .tab-button.active {
            background: var(--white);
            color: var(--primary-color);
            border-bottom-color: var(--primary-color);
        }
        
        .tab-content {
            display: none;
            padding: 30px;
        }
        
        .tab-content.active {
            display: block;
        }
        
        .settings-section {
            margin-bottom: 30px;
        }
        
        .settings-section h3 {
            color: var(--gray-800);
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 600;
            padding-bottom: 10px;
            border-bottom: 2px solid var(--gray-200);
        }
        
        .settings-section h3 i {
            color: var(--primary-color);
            font-size: 18px;
        }
        
        .settings-section h4 {
            color: var(--gray-700);
            margin: 25px 0 15px 0;
            font-weight: 600;
        }
        
        .settings-form .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .settings-form .form-group {
            display: flex;
            flex-direction: column;
        }
        
        .settings-form .form-group label {
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--gray-700);
            font-size: 14px;
        }
        
        .settings-form .form-group input,
        .settings-form .form-group select,
        .settings-form .form-group textarea {
            padding: 12px 15px;
            border: 2px solid var(--gray-300);
            border-radius: var(--border-radius);
            font-size: 14px;
            transition: var(--transition);
            font-family: inherit;
        }
        
        .settings-form .form-group input:focus,
        .settings-form .form-group select:focus,
        .settings-form .form-group textarea:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(229, 57, 53, 0.1);
        }
        
        .notification-types,
        .security-options {
            background: var(--gray-50);
            border-radius: var(--border-radius);
            padding: 20px;
            margin: 20px 0;
        }
        
        .checkbox-group {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        
        .checkbox-label {
            display: flex;
            align-items: center;
            gap: 12px;
            cursor: pointer;
            font-weight: 500;
            color: var(--gray-700);
        }
        
        .checkbox-label input[type="checkbox"] {
            display: none;
        }
        
        .checkmark {
            width: 20px;
            height: 20px;
            border: 2px solid var(--gray-300);
            border-radius: 4px;
            position: relative;
            transition: var(--transition);
        }
        
        .checkbox-label input[type="checkbox"]:checked + .checkmark {
            background: var(--primary-color);
            border-color: var(--primary-color);
        }
        
        .checkbox-label input[type="checkbox"]:checked + .checkmark::after {
            content: '\f00c';
            font-family: 'Font Awesome 6 Free';
            font-weight: 900;
            color: var(--white);
            font-size: 12px;
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
        }
        
        .maintenance-section {
            background: var(--gray-50);
            border-radius: var(--border-radius);
            padding: 25px;
            margin-bottom: 25px;
            border-right: 4px solid var(--primary-color);
        }
        
        .maintenance-toggle {
            display: flex;
            align-items: center;
            gap: 20px;
        }
        
        .toggle-switch {
            position: relative;
            display: inline-block;
            width: 60px;
            height: 34px;
        }
        
        .toggle-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }
        
        .toggle-slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: var(--gray-300);
            transition: var(--transition);
            border-radius: 34px;
        }
        
        .toggle-slider:before {
            position: absolute;
            content: "";
            height: 26px;
            width: 26px;
            left: 4px;
            bottom: 4px;
            background-color: white;
            transition: var(--transition);
            border-radius: 50%;
            box-shadow: 0 2px 4px rgba(0,0,0,0.2);
        }
        
        .toggle-switch input:checked + .toggle-slider {
            background-color: var(--primary-color);
        }
        
        .toggle-switch input:checked + .toggle-slider:before {
            transform: translateX(26px);
        }
        
        .toggle-info strong {
            color: var(--gray-800);
            display: block;
            margin-bottom: 5px;
        }
        
        .toggle-info p {
            color: var(--gray-600);
            font-size: 14px;
            margin: 0;
        }
        
        .backup-controls {
            display: flex;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
        }
        
        .inline-form {
            margin: 0;
        }
        
        .backup-info p {
            margin: 5px 0;
            color: var(--gray-600);
            font-size: 14px;
        }
        
        .log-info {
            color: var(--gray-600);
            font-size: 14px;
            margin-top: 10px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .system-info {
            background: var(--white);
            border-radius: var(--border-radius);
            padding: 20px;
            border: 1px solid var(--gray-200);
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
        }
        
        .info-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 0;
            border-bottom: 1px solid var(--gray-200);
        }
        
        .info-item:last-child {
            border-bottom: none;
        }
        
        .info-item label {
            font-weight: 600;
            color: var(--gray-700);
        }
        
        .info-item span {
            color: var(--gray-600);
            font-family: 'Roboto', monospace;
        }
        
        .form-actions {
            display: flex;
            gap: 15px;
            justify-content: flex-end;
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid var(--gray-200);
        }
        
        /* Responsive Design */
        @media (max-width: 1200px) {
            .system-overview {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .settings-tabs {
                flex-wrap: wrap;
            }
            
            .tab-button {
                flex: 1;
                justify-content: center;
                min-width: 150px;
            }
        }
        
        @media (max-width: 768px) {
            .system-overview {
                grid-template-columns: 1fr;
            }
            
            .overview-card {
                padding: 20px 15px;
            }
            
            .tab-content {
                padding: 20px 15px;
            }
            
            .settings-form .form-row {
                grid-template-columns: 1fr;
                gap: 15px;
            }
            
            .maintenance-toggle {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            
            .backup-controls {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .info-grid {
                grid-template-columns: 1fr;
            }
            
            .form-actions {
                flex-direction: column;
            }
            
            .checkbox-group {
                gap: 12px;
            }
        }
        
        @media (max-width: 480px) {
            .tab-button {
                padding: 15px 12px;
                font-size: 13px;
            }
            
            .overview-card {
                flex-direction: column;
                text-align: center;
                gap: 15px;
            }
            
            .overview-icon {
                width: 50px;
                height: 50px;
                font-size: 1.2rem;
            }
            
            .maintenance-section {
                padding: 15px;
            }
            
            .settings-section h3 {
                font-size: 1.1rem;
            }
        }
        
        /* Enhanced animations */
        .overview-card,
        .settings-container,
        .maintenance-section {
            animation: fadeInUp 0.5s ease;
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
        
        .tab-content {
            animation: fadeIn 0.3s ease;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        /* Enhanced form interactions */
        .settings-form input:valid {
            border-color: var(--success-color);
        }
        
        .settings-form input:invalid:not(:placeholder-shown) {
            border-color: var(--danger-color);
        }
        
        .settings-form input:focus:valid {
            box-shadow: 0 0 0 3px rgba(76, 175, 80, 0.1);
        }
        
        .settings-form input:focus:invalid {
            box-shadow: 0 0 0 3px rgba(229, 57, 53, 0.1);
        }
        
        /* Loading states */
        .btn.loading {
            position: relative;
            pointer-events: none;
            opacity: 0.7;
        }
        
        .btn.loading::after {
            content: '';
            position: absolute;
            width: 16px;
            height: 16px;
            margin: auto;
            border: 2px solid transparent;
            border-top-color: currentColor;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        /* Success states */
        .form-group.success input {
            border-color: var(--success-color);
            background: rgba(76, 175, 80, 0.05);
        }
        
        .form-group.error input {
            border-color: var(--danger-color);
            background: rgba(229, 57, 53, 0.05);
        }
        
        /* Enhanced checkbox animations */
        .checkbox-label:hover .checkmark {
            border-color: var(--primary-color);
            transform: scale(1.1);
        }
        
        .checkbox-label input[type="checkbox"]:checked + .checkmark {
            animation: checkboxCheck 0.3s ease;
        }
        
        @keyframes checkboxCheck {
            0% { transform: scale(0.8); }
            50% { transform: scale(1.2); }
            100% { transform: scale(1); }
        }
        
        /* Toggle switch enhancements */
        .toggle-switch:hover .toggle-slider {
            box-shadow: 0 0 10px rgba(229, 57, 53, 0.3);
        }
        
        .toggle-switch input:checked + .toggle-slider {
            box-shadow: 0 0 15px rgba(229, 57, 53, 0.4);
        }
        
        /* Print styles */
        @media print {
            .settings-tabs,
            .form-actions,
            .backup-controls {
                display: none !important;
            }
            
            .tab-content {
                display: block !important;
                page-break-inside: avoid;
            }
            
            .maintenance-section {
                border: 1px solid var(--gray-300);
                box-shadow: none;
            }
        }
        
        /* High contrast mode */
        @media (prefers-contrast: high) {
            .overview-card,
            .settings-container,
            .maintenance-section {
                border: 2px solid var(--gray-800);
            }
            
            .overview-icon {
                border: 2px solid var(--white);
            }
            
            .checkmark {
                border-width: 3px;
            }
        }
        
        /* Dark theme adjustments */
        @media (prefers-color-scheme: dark) {
            .toggle-slider:before {
                background-color: var(--gray-200);
            }
            
            .system-info {
                background: var(--gray-800);
                border-color: var(--gray-600);
            }
            
            .notification-types,
            .security-options,
            .maintenance-section {
                background: var(--gray-800);
                border-color: var(--gray-600);
            }
        }
        
        /* Enhanced focus indicators */
        .tab-button:focus {
            outline: 2px solid var(--primary-color);
            outline-offset: -2px;
        }
        
        .toggle-switch:focus-within .toggle-slider {
            outline: 2px solid var(--primary-color);
            outline-offset: 2px;
        }
        
        /* Tooltip styles for system info */
        .info-item[title] {
            cursor: help;
        }
        
        .info-item[title]:hover {
            background: var(--gray-50);
            border-radius: var(--border-radius);
            margin: 0 -10px;
            padding: 12px 10px;
        }
        
        /* Enhanced status indicator */
        .status-indicator i {
            animation: none;
        }
        
        .status-indicator.maintenance i {
            animation: rotate 2s linear infinite;
        }
        
        @keyframes rotate {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        /* File upload styling (if needed) */
        input[type="file"] {
            padding: 10px;
            background: var(--gray-50);
            border: 2px dashed var(--gray-300);
            border-radius: var(--border-radius);
            cursor: pointer;
            transition: var(--transition);
        }
        
        input[type="file"]:hover {
            border-color: var(--primary-color);
            background: rgba(229, 57, 53, 0.05);
        }
        
        /* Enhanced button styles for specific actions */
        .btn.btn-success {
            background: linear-gradient(135deg, var(--success-color), #66bb6a);
        }
        
        .btn.btn-warning {
            background: linear-gradient(135deg, var(--warning-color), #ffb74d);
            color: var(--white);
        }
        
        .btn.btn-success:hover,
        .btn.btn-warning:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }
    </style>
</body>
</html>