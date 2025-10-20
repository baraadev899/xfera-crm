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
$userObj = new User($db);

// معالجة تحديث البيانات
if ($_POST && isset($_POST['action'])) {
    switch ($_POST['action']) {
        case 'update_profile':
            try {
                // فحص إذا كان الإيميل موجود لمستخدم آخر
                if ($userObj->emailExists($_POST['email'], $_SESSION['user_id'])) {
                    $message = 'البريد الإلكتروني مستخدم من قبل مستخدم آخر';
                    $messageType = 'error';
                } else {
                    $updateData = [
                        'name' => $_POST['name'],
                        'email' => $_POST['email'],
                        'phone' => $_POST['phone'],
                        'department' => $_POST['department']
                    ];
                    
                    $result = $userObj->update($_SESSION['user_id'], $updateData);
                    $message = $result['message'];
                    $messageType = $result['success'] ? 'success' : 'error';
                    
                    if ($result['success']) {
                        // تحديث بيانات الجلسة
                        $_SESSION['user_name'] = $_POST['name'];
                        $_SESSION['user_email'] = $_POST['email'];
                    }
                }
            } catch (Exception $e) {
                $message = 'خطأ: ' . $e->getMessage();
                $messageType = 'error';
            }
            break;
            
        case 'change_password':
            try {
                $currentPassword = $_POST['current_password'];
                $newPassword = $_POST['new_password'];
                $confirmPassword = $_POST['confirm_password'];
                
                // التحقق من كلمة المرور الحالية
                $stmt = $db->prepare("SELECT password FROM users WHERE id = ?");
                $stmt->execute([$_SESSION['user_id']]);
                $user = $stmt->fetch();
                
                if (!password_verify($currentPassword, $user['password'])) {
                    $message = 'كلمة المرور الحالية غير صحيحة';
                    $messageType = 'error';
                } elseif ($newPassword !== $confirmPassword) {
                    $message = 'كلمة المرور الجديدة وتأكيدها غير متطابقين';
                    $messageType = 'error';
                } elseif (strlen($newPassword) < 6) {
                    $message = 'كلمة المرور يجب أن تكون 6 أحرف على الأقل';
                    $messageType = 'error';
                } else {
                    $result = $userObj->updatePassword($_SESSION['user_id'], $newPassword);
                    $message = $result['message'];
                    $messageType = $result['success'] ? 'success' : 'error';
                }
            } catch (Exception $e) {
                $message = 'خطأ: ' . $e->getMessage();
                $messageType = 'error';
            }
            break;
            
        case 'upload_avatar':
            try {
                if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] == 0) {
                    $uploadDir = 'uploads/avatars/';
                    if (!file_exists($uploadDir)) {
                        mkdir($uploadDir, 0777, true);
                    }
                    
                    $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
                    $fileType = $_FILES['avatar']['type'];
                    
                    if (!in_array($fileType, $allowedTypes)) {
                        $message = 'نوع الملف غير مدعوم. يرجى رفع صورة JPG, PNG أو GIF';
                        $messageType = 'error';
                    } elseif ($_FILES['avatar']['size'] > 2 * 1024 * 1024) {
                        $message = 'حجم الملف كبير جداً. الحد الأقصى 2 ميجابايت';
                        $messageType = 'error';
                    } else {
                        $fileName = 'avatar_' . $_SESSION['user_id'] . '_' . time() . '.' . pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION);
                        $uploadPath = $uploadDir . $fileName;
                        
                        if (move_uploaded_file($_FILES['avatar']['tmp_name'], $uploadPath)) {
                            // تحديث مسار الصورة في قاعدة البيانات
                            $updateData = ['avatar' => $uploadPath];
                            $result = $userObj->update($_SESSION['user_id'], $updateData);
                            
                            if ($result['success']) {
                                $_SESSION['user_avatar'] = $uploadPath;
                                $message = 'تم رفع الصورة الشخصية بنجاح';
                                $messageType = 'success';
                            } else {
                                $message = 'فشل في حفظ مسار الصورة';
                                $messageType = 'error';
                            }
                        } else {
                            $message = 'فشل في رفع الصورة';
                            $messageType = 'error';
                        }
                    }
                } else {
                    $message = 'يرجى اختيار صورة للرفع';
                    $messageType = 'error';
                }
            } catch (Exception $e) {
                $message = 'خطأ: ' . $e->getMessage();
                $messageType = 'error';
            }
            break;
    }
}

// جلب بيانات المستخدم الحالي
try {
    $currentUser = $userObj->getById($_SESSION['user_id']);
    
    // إحصائيات المستخدم
    if ($_SESSION['user_role'] == 'employee') {
        // إحصائيات الموظف
        $stmt = $db->prepare("
            SELECT 
                COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_tasks,
                COUNT(CASE WHEN status = 'in_progress' THEN 1 END) as active_tasks,
                COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_tasks,
                COUNT(*) as total_tasks
            FROM tasks 
            WHERE assigned_to = ?
        ");
        $stmt->execute([$_SESSION['user_id']]);
        $userStats = $stmt->fetch();
    } else {
        // إحصائيات المدير
        $stmt = $db->prepare("
            SELECT 
                COUNT(DISTINCT p.id) as managed_projects,
                COUNT(DISTINCT t.id) as assigned_tasks,
                COUNT(CASE WHEN t.status = 'completed' THEN 1 END) as completed_tasks,
                COUNT(CASE WHEN p.status = 'completed' THEN 1 END) as completed_projects
            FROM projects p
            LEFT JOIN tasks t ON p.id = t.project_id
            WHERE p.manager_id = ? OR t.assigned_by = ?
        ");
        $stmt->execute([$_SESSION['user_id'], $_SESSION['user_id']]);
        $userStats = $stmt->fetch();
    }
    
    // آخر الأنشطة
    $stmt = $db->prepare("
        SELECT action, description, created_at 
        FROM audit_logs 
        WHERE user_id = ? 
        ORDER BY created_at DESC 
        LIMIT 10
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $recentActivities = $stmt->fetchAll();
    
} catch (Exception $e) {
    $currentUser = null;
    $userStats = [];
    $recentActivities = [];
    $message = 'خطأ في جلب البيانات: ' . $e->getMessage();
    $messageType = 'error';
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>الملف الشخصي - Xfera Media</title>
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
                    <h1>الملف الشخصي</h1>
                </div>

                <div class="profile-container">
                    <!-- Profile Overview -->
                    <div class="profile-overview">
                        <div class="profile-card">
                            <div class="profile-avatar-section">
                                <div class="avatar-container">
                                    <img src="<?php echo htmlspecialchars($currentUser['avatar'] ?? 'assets/images/default-avatar.png'); ?>" 
                                         alt="صورة شخصية" class="profile-avatar" id="currentAvatar">
                                    <div class="avatar-overlay" onclick="document.getElementById('avatarInput').click()">
                                        <i class="fas fa-camera"></i>
                                        <span>تغيير الصورة</span>
                                    </div>
                                </div>
                                <form method="POST" enctype="multipart/form-data" id="avatarForm" style="display: none;">
                                    <input type="hidden" name="action" value="upload_avatar">
                                    <input type="file" id="avatarInput" name="avatar" accept="image/*" onchange="uploadAvatar()">
                                </form>
                            </div>
                            
                            <div class="profile-info">
                                <h2><?php echo htmlspecialchars($currentUser['name']); ?></h2>
                                <p class="user-role">
                                    <?php 
                                    $roleNames = [
                                        'super_admin' => 'مدير عام',
                                        'admin' => 'مدير',
                                        'hr' => 'موارد بشرية',
                                        'sales' => 'مبيعات',
                                        'employee' => 'موظف'
                                    ];
                                    echo $roleNames[$currentUser['role']] ?? $currentUser['role']; 
                                    ?>
                                </p>
                                <p class="user-department"><?php echo htmlspecialchars($currentUser['department'] ?? 'غير محدد'); ?></p>
                                <p class="join-date">
                                    <i class="fas fa-calendar"></i>
                                    انضم في <?php echo date('Y/m/d', strtotime($currentUser['created_at'])); ?>
                                </p>
                                <p class="last-login">
                                    <i class="fas fa-clock"></i>
                                    آخر دخول: <?php echo $currentUser['last_login'] ? date('Y/m/d H:i', strtotime($currentUser['last_login'])) : 'لم يسجل دخول من قبل'; ?>
                                </p>
                            </div>
                        </div>

                        <!-- User Statistics -->
                        <div class="user-stats">
                            <?php if ($_SESSION['user_role'] == 'employee'): ?>
                                <div class="stat-item">
                                    <div class="stat-icon">
                                        <i class="fas fa-tasks"></i>
                                    </div>
                                    <div class="stat-content">
                                        <span class="stat-number"><?php echo $userStats['total_tasks'] ?? 0; ?></span>
                                        <span class="stat-label">إجمالي المهام</span>
                                    </div>
                                </div>
                                <div class="stat-item">
                                    <div class="stat-icon">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    <div class="stat-content">
                                        <span class="stat-number"><?php echo $userStats['completed_tasks'] ?? 0; ?></span>
                                        <span class="stat-label">مهام مكتملة</span>
                                    </div>
                                </div>
                                <div class="stat-item">
                                    <div class="stat-icon">
                                        <i class="fas fa-spinner"></i>
                                    </div>
                                    <div class="stat-content">
                                        <span class="stat-number"><?php echo $userStats['active_tasks'] ?? 0; ?></span>
                                        <span class="stat-label">مهام نشطة</span>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="stat-item">
                                    <div class="stat-icon">
                                        <i class="fas fa-project-diagram"></i>
                                    </div>
                                    <div class="stat-content">
                                        <span class="stat-number"><?php echo $userStats['managed_projects'] ?? 0; ?></span>
                                        <span class="stat-label">مشاريع مُدارة</span>
                                    </div>
                                </div>
                                <div class="stat-item">
                                    <div class="stat-icon">
                                        <i class="fas fa-tasks"></i>
                                    </div>
                                    <div class="stat-content">
                                        <span class="stat-number"><?php echo $userStats['assigned_tasks'] ?? 0; ?></span>
                                        <span class="stat-label">مهام مُكلفة</span>
                                    </div>
                                </div>
                                <div class="stat-item">
                                    <div class="stat-icon">
                                        <i class="fas fa-trophy"></i>
                                    </div>
                                    <div class="stat-content">
                                        <span class="stat-number"><?php echo $userStats['completed_projects'] ?? 0; ?></span>
                                        <span class="stat-label">مشاريع مكتملة</span>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Profile Forms -->
                    <div class="profile-forms">
                        <!-- Update Profile Form -->
                        <div class="form-section">
                            <h3><i class="fas fa-user-edit"></i> تحديث البيانات الشخصية</h3>
                            <form method="POST" class="profile-form">
                                <input type="hidden" name="action" value="update_profile">
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="name">الاسم الكامل</label>
                                        <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($currentUser['name']); ?>" required>
                                    </div>
                                    <div class="form-group">
                                        <label for="email">البريد الإلكتروني</label>
                                        <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($currentUser['email']); ?>" required>
                                    </div>
                                </div>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="phone">رقم الهاتف</label>
                                        <input type="text" id="phone" name="phone" value="<?php echo htmlspecialchars($currentUser['phone'] ?? ''); ?>">
                                    </div>
                                    <div class="form-group">
                                        <label for="department">القسم</label>
                                        <input type="text" id="department" name="department" value="<?php echo htmlspecialchars($currentUser['department'] ?? ''); ?>">
                                    </div>
                                </div>
                                
                                <div class="form-actions">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-save"></i>
                                        حفظ التغييرات
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- Change Password Form -->
                        <div class="form-section">
                            <h3><i class="fas fa-lock"></i> تغيير كلمة المرور</h3>
                            <form method="POST" class="profile-form" id="passwordForm">
                                <input type="hidden" name="action" value="change_password">
                                
                                <div class="form-group">
                                    <label for="current_password">كلمة المرور الحالية</label>
                                    <input type="password" id="current_password" name="current_password" required>
                                </div>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="new_password">كلمة المرور الجديدة</label>
                                        <input type="password" id="new_password" name="new_password" required minlength="6">
                                    </div>
                                    <div class="form-group">
                                        <label for="confirm_password">تأكيد كلمة المرور</label>
                                        <input type="password" id="confirm_password" name="confirm_password" required minlength="6">
                                    </div>
                                </div>
                                
                                <div class="password-strength">
                                    <div class="strength-meter">
                                        <div class="strength-fill" id="strengthFill"></div>
                                    </div>
                                    <span class="strength-text" id="strengthText">ادخل كلمة مرور</span>
                                </div>
                                
                                <div class="form-actions">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-key"></i>
                                        تغيير كلمة المرور
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Recent Activities -->
                <div class="activities-section">
                    <h3><i class="fas fa-history"></i> آخر الأنشطة</h3>
                    <div class="activities-list">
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
                                            echo $time->format('Y/m/d H:i');
                                            ?>
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script src="assets/js/dashboard.js"></script>
    <script>
        // Avatar upload function
        function uploadAvatar() {
            const form = document.getElementById('avatarForm');
            const file = document.getElementById('avatarInput').files[0];
            
            if (file) {
                // Validate file type
                const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
                const fileType = file.type;
                
                if (!allowedTypes.includes(fileType)) {
                    alert('نوع الملف غير مدعوم. يرجى رفع صورة JPG, PNG أو GIF');
                    return;
                }
                
                // Validate file size (2MB)
                if (file.size > 2 * 1024 * 1024) {
                    alert('حجم الملف كبير جداً. الحد الأقصى 2 ميجابايت');
                    return;
                }
                
                // Preview the image
                const reader = new FileReader();
                reader.onload = function(e) {
                    document.getElementById('currentAvatar').src = e.target.result;
                };
                reader.readAsDataURL(file);
                
                // Submit the form
                form.submit();
            }
        }
        
        // Password strength checker
        document.getElementById('new_password').addEventListener('input', function() {
            const password = this.value;
            const strengthFill = document.getElementById('strengthFill');
            const strengthText = document.getElementById('strengthText');
            
            let strength = 0;
            let text = '';
            let color = '';
            
            if (password.length >= 6) strength++;
            if (password.match(/[a-z]/)) strength++;
            if (password.match(/[A-Z]/)) strength++;
            if (password.match(/[0-9]/)) strength++;
            if (password.match(/[^a-zA-Z0-9]/)) strength++;
            
            switch (strength) {
                case 0:
                case 1:
                    text = 'ضعيفة جداً';
                    color = '#f44336';
                    break;
                case 2:
                    text = 'ضعيفة';
                    color = '#ff9800';
                    break;
                case 3:
                    text = 'متوسطة';
                    color = '#ffeb3b';
                    break;
                case 4:
                    text = 'قوية';
                    color = '#8bc34a';
                    break;
                case 5:
                    text = 'قوية جداً';
                    color = '#4caf50';
                    break;
            }
            
            strengthFill.style.width = (strength * 20) + '%';
            strengthFill.style.backgroundColor = color;
            strengthText.textContent = text;
            strengthText.style.color = color;
        });
        
        // Password confirmation validation
        document.getElementById('passwordForm').addEventListener('submit', function(e) {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            
            if (newPassword !== confirmPassword) {
                e.preventDefault();
                alert('كلمة المرور الجديدة وتأكيدها غير متطابقين');
                return false;
            }
            
            if (newPassword.length < 6) {
                e.preventDefault();
                alert('كلمة المرور يجب أن تكون 6 أحرف على الأقل');
                return false;
            }
        });
        
        // Real-time password confirmation check
        document.getElementById('confirm_password').addEventListener('input', function() {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = this.value;
            
            if (confirmPassword && newPassword !== confirmPassword) {
                this.style.borderColor = '#f44336';
            } else {
                this.style.borderColor = '#4caf50';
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
        
        // Form validation for profile update
        document.querySelector('form[action*="update_profile"]').addEventListener('submit', function(e) {
            const name = document.getElementById('name').value.trim();
            const email = document.getElementById('email').value.trim();
            
            if (!name) {
                e.preventDefault();
                alert('يرجى إدخال الاسم الكامل');
                return false;
            }
            
            if (!email || !email.includes('@')) {
                e.preventDefault();
                alert('يرجى إدخال بريد إلكتروني صحيح');
                return false;
            }
        });
        
        console.log('✅ Profile page loaded successfully');
    </script>
    
    <style>
        .profile-container {
            display: grid;
            grid-template-columns: 1fr 2fr;
            gap: 30px;
            margin-bottom: 30px;
        }
        
        .profile-overview {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }
        
        .profile-card {
            background: var(--white);
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            padding: 30px;
            text-align: center;
            transition: var(--transition);
        }
        
        .profile-card:hover {
            box-shadow: var(--shadow-lg);
        }
        
        .profile-avatar-section {
            margin-bottom: 20px;
        }
        
        .avatar-container {
            position: relative;
            width: 120px;
            height: 120px;
            margin: 0 auto 15px;
            cursor: pointer;
        }
        
        .profile-avatar {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid var(--primary-color);
            transition: var(--transition);
            box-shadow: 0 4px 20px rgba(229, 57, 53, 0.3);
        }
        
        .avatar-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.7);
            border-radius: 50%;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            opacity: 0;
            transition: var(--transition);
            color: white;
            font-size: 12px;
        }
        
        .avatar-overlay i {
            font-size: 20px;
            margin-bottom: 5px;
        }
        
        .avatar-container:hover .avatar-overlay {
            opacity: 1;
        }
        
        .avatar-container:hover .profile-avatar {
            transform: scale(1.05);
        }
        
        .profile-info h2 {
            color: var(--gray-800);
            margin-bottom: 5px;
            font-weight: 700;
        }
        
        .user-role {
            color: var(--primary-color);
            font-weight: 600;
            margin-bottom: 5px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .user-department {
            color: var(--gray-600);
            margin-bottom: 15px;
            font-style: italic;
        }
        
        .join-date, .last-login {
            color: var(--gray-500);
            font-size: 14px;
            margin-bottom: 5px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        
        .join-date i, .last-login i {
            color: var(--primary-color);
            font-size: 12px;
        }
        
        .user-stats {
            background: var(--white);
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            padding: 20px;
            transition: var(--transition);
        }
        
        .user-stats:hover {
            box-shadow: var(--shadow-lg);
        }
        
        .stat-item {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 15px 0;
            border-bottom: 1px solid var(--gray-200);
            transition: var(--transition);
        }
        
        .stat-item:last-child {
            border-bottom: none;
        }
        
        .stat-item:hover {
            background: var(--gray-50);
            margin: 0 -10px;
            padding: 15px 10px;
            border-radius: var(--border-radius);
        }
        
        .stat-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary-color), var(--primary-light));
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-size: 16px;
            box-shadow: 0 4px 15px rgba(229, 57, 53, 0.3);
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
            margin-top: 2px;
        }
        
        .profile-forms {
            display: flex;
            flex-direction: column;
            gap: 25px;
        }
        
        .form-section {
            background: var(--white);
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            padding: 25px;
            transition: var(--transition);
        }
        
        .form-section:hover {
            box-shadow: var(--shadow-lg);
        }
        
        .form-section h3 {
            color: var(--gray-800);
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 600;
            padding-bottom: 10px;
            border-bottom: 2px solid var(--gray-200);
        }
        
        .form-section h3 i {
            color: var(--primary-color);
            font-size: 18px;
        }
        
        .profile-form .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .profile-form .form-group {
            display: flex;
            flex-direction: column;
        }
        
        .profile-form .form-group label {
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--gray-700);
            font-size: 14px;
        }
        
        .profile-form .form-group input {
            padding: 12px 15px;
            border: 2px solid var(--gray-300);
            border-radius: var(--border-radius);
            font-size: 14px;
            transition: var(--transition);
            font-family: inherit;
        }
        
        .profile-form .form-group input:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(229, 57, 53, 0.1);
            transform: translateY(-1px);
        }
        
        .password-strength {
            margin: 15px 0;
        }
        
        .strength-meter {
            width: 100%;
            height: 6px;
            background: var(--gray-200);
            border-radius: 3px;
            overflow: hidden;
            margin-bottom: 8px;
            position: relative;
        }
        
        .strength-fill {
            height: 100%;
            width: 0%;
            transition: var(--transition);
            border-radius: 3px;
            position: relative;
        }
        
        .strength-fill::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
            animation: shimmer 2s infinite;
        }
        
        @keyframes shimmer {
            0% { transform: translateX(-100%); }
            100% { transform: translateX(100%); }
        }
        
        .strength-text {
            font-size: 12px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .strength-text::before {
            content: '';
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: currentColor;
        }
        
        .form-actions {
            display: flex;
            gap: 15px;
            justify-content: flex-end;
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid var(--gray-200);
        }
        
        .activities-section {
            background: var(--white);
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            padding: 25px;
            transition: var(--transition);
        }
        
        .activities-section:hover {
            box-shadow: var(--shadow-lg);
        }
        
        .activities-section h3 {
            color: var(--gray-800);
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 600;
            padding-bottom: 10px;
            border-bottom: 2px solid var(--gray-200);
        }
        
        .activities-section h3 i {
            color: var(--primary-color);
            font-size: 18px;
        }
        
        .activities-list {
            max-height: 400px;
            overflow-y: auto;
            position: relative;
        }
        
        .activities-list::-webkit-scrollbar {
            width: 6px;
        }
        
        .activities-list::-webkit-scrollbar-track {
            background: var(--gray-100);
            border-radius: 3px;
        }
        
        .activities-list::-webkit-scrollbar-thumb {
            background: var(--gray-400);
            border-radius: 3px;
        }
        
        .activities-list::-webkit-scrollbar-thumb:hover {
            background: var(--gray-500);
        }
        
        .activity-item {
            display: flex;
            align-items: flex-start;
            gap: 15px;
            padding: 15px 0;
            border-bottom: 1px solid var(--gray-200);
            transition: var(--transition);
        }
        
        .activity-item:last-child {
            border-bottom: none;
        }
        
        .activity-item:hover {
            background: var(--gray-50);
            margin: 0 -15px;
            padding: 15px;
            border-radius: var(--border-radius);
        }
        
        .activity-icon {
            width: 35px;
            height: 35px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary-color), var(--primary-light));
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-size: 14px;
            flex-shrink: 0;
            box-shadow: 0 4px 10px rgba(229, 57, 53, 0.3);
        }
        
        .activity-content {
            flex: 1;
        }
        
        .activity-content p {
            color: var(--gray-800);
            font-weight: 500;
            margin-bottom: 5px;
            font-size: 14px;
            line-height: 1.4;
        }
        
        .activity-time {
            color: var(--gray-500);
            font-size: 12px;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .activity-time::before {
            content: '\f017';
            font-family: 'Font Awesome 6 Free';
            font-weight: 900;
            font-size: 10px;
        }
        
        .no-activities {
            text-align: center;
            padding: 40px 20px;
            color: var(--gray-500);
        }
        
        .no-activities i {
            font-size: 3rem;
            margin-bottom: 15px;
            opacity: 0.3;
        }
        
        .no-activities p {
            font-size: 16px;
            margin: 0;
        }
        
        /* Responsive Design */
        @media (max-width: 1200px) {
            .profile-container {
                grid-template-columns: 1fr;
                gap: 20px;
            }
            
            .profile-overview {
                flex-direction: row;
                gap: 20px;
            }
            
            .profile-card {
                flex: 1;
            }
            
            .user-stats {
                flex: 1;
                display: grid;
                grid-template-columns: repeat(3, 1fr);
                gap: 15px;
                align-content: start;
            }
            
            .stat-item {
                border-bottom: none;
                border: 1px solid var(--gray-200);
                padding: 15px;
                border-radius: var(--border-radius);
                background: var(--gray-50);
            }
        }
        
        @media (max-width: 768px) {
            .profile-overview {
                flex-direction: column;
            }
            
            .user-stats {
                display: flex;
                flex-direction: column;
            }
            
            .stat-item {
                border: none;
                border-bottom: 1px solid var(--gray-200);
                border-radius: 0;
                background: transparent;
            }
            
            .stat-item:last-child {
                border-bottom: none;
            }
            
            .profile-form .form-row {
                grid-template-columns: 1fr;
                gap: 15px;
            }
            
            .form-section {
                padding: 20px 15px;
            }
            
            .activities-section {
                padding: 20px 15px;
            }
            
            .profile-card {
                padding: 20px 15px;
            }
            
            .avatar-container {
                width: 100px;
                height: 100px;
            }
            
            .profile-info h2 {
                font-size: 1.3rem;
            }
        }
        
        @media (max-width: 480px) {
            .dashboard-content {
                padding: 15px;
            }
            
            .profile-overview {
                gap: 15px;
            }
            
            .form-section,
            .activities-section,
            .profile-card,
            .user-stats {
                padding: 15px;
            }
            
            .avatar-container {
                width: 80px;
                height: 80px;
            }
            
            .stat-number {
                font-size: 1.2rem;
            }
            
            .form-actions {
                flex-direction: column;
            }
        }
        
        /* Enhanced animations */
        .profile-card,
        .user-stats,
        .form-section,
        .activities-section {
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
        
        .stat-item:nth-child(1) { animation-delay: 0.1s; }
        .stat-item:nth-child(2) { animation-delay: 0.2s; }
        .stat-item:nth-child(3) { animation-delay: 0.3s; }
        
        .activity-item {
            animation: fadeInLeft 0.3s ease;
        }
        
        @keyframes fadeInLeft {
            from {
                opacity: 0;
                transform: translateX(-20px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }
        
        /* Enhanced form interactions */
        .profile-form input:valid {
            border-color: var(--success-color);
        }
        
        .profile-form input:invalid:not(:placeholder-shown) {
            border-color: var(--danger-color);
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
        
        /* Print styles */
        @media print {
            .activities-section,
            .form-section {
                box-shadow: none;
                border: 1px solid var(--gray-300);
            }
            
            .profile-container {
                grid-template-columns: 1fr;
            }
            
            .form-actions,
            .avatar-overlay {
                display: none !important;
            }
        }
        
        /* High contrast mode */
        @media (prefers-contrast: high) {
            .profile-card,
            .user-stats,
            .form-section,
            .activities-section {
                border: 2px solid var(--gray-800);
            }
            
            .stat-icon,
            .activity-icon {
                border: 2px solid var(--white);
            }
        }
        
        /* Dark theme adjustments */
        @media (prefers-color-scheme: dark) {
            .profile-avatar {
                border-color: var(--primary-light);
            }
            
            .avatar-overlay {
                background: rgba(255, 255, 255, 0.2);
                color: var(--gray-100);
            }
            
            .strength-meter {
                background: var(--gray-600);
            }
        }
    </style>
</body>
</html>