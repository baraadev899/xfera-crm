<?php
session_start();

// إذا كان المستخدم مسجل دخول، إعادة توجيه للوحة التحكم
if (isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
    header('Location: dashboard.php');
    exit();
}

require_once 'config/config.php';
require_once 'config/database.php';
require_once 'classes/User.php';

$error = '';
$success = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $remember = isset($_POST['remember']);
    
    // التحقق من صحة البيانات
    if (empty($email)) {
        $error = 'البريد الإلكتروني مطلوب';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'البريد الإلكتروني غير صحيح';
    } elseif (empty($password)) {
        $error = 'كلمة المرور مطلوبة';
    } elseif (strlen($password) < 6) {
        $error = 'كلمة المرور يجب أن تكون 6 أحرف على الأقل';
    } else {
        try {
            $database = new Database();
            $db = $database->getConnection();
            
            if ($db) {
                $user = new User($db);
                $loginResult = $user->login($email, $password);
                
                if ($loginResult['success']) {
                    // تسجيل الدخول ناجح
                    $_SESSION['user_id'] = $loginResult['user']['id'];
                    $_SESSION['user_name'] = $loginResult['user']['name'];
                    $_SESSION['user_email'] = $loginResult['user']['email'];
                    $_SESSION['user_role'] = $loginResult['user']['role'];
                    $_SESSION['user_avatar'] = $loginResult['user']['avatar'] ?? 'assets/images/default-avatar.png';
                    $_SESSION['logged_in'] = true;
                    $_SESSION['login_time'] = time();
                    
                    // إذا تم اختيار "تذكرني"
                    if ($remember) {
                        $token = bin2hex(random_bytes(32));
                        $expires = time() + (30 * 24 * 60 * 60); // 30 يوم
                        
                        // حفظ التوكن في قاعدة البيانات
                        try {
                            $stmt = $db->prepare("INSERT INTO user_sessions (user_id, session_token, expires_at) VALUES (?, ?, ?)");
                            $stmt->execute([
                                $loginResult['user']['id'],
                                $token,
                                date('Y-m-d H:i:s', $expires)
                            ]);
                            
                            // إنشاء كوكي
                            setcookie('remember_token', $token, $expires, '/', '', false, true);
                        } catch (Exception $e) {
                            // فشل في حفظ "تذكرني" - لكن لا نفشل تسجيل الدخول
                            error_log('Failed to save remember token: ' . $e->getMessage());
                        }
                    }
                    
                    // تسجيل عملية تسجيل الدخول
                    $user->logActivity(
                        $loginResult['user']['id'],
                        'user_login',
                        'تم تسجيل الدخول بنجاح'
                    );
                    
                    $success = 'تم تسجيل الدخول بنجاح';
                    
                    // إعادة التوجيه بعد ثانيتين
                    header('Refresh: 2; URL=dashboard.php');
                } else {
                    $error = $loginResult['message'];
                    
                    // تسجيل محاولة دخول فاشلة
                    error_log('Failed login attempt for email: ' . $email . ' from IP: ' . $_SERVER['REMOTE_ADDR']);
                }
            } else {
                $error = 'فشل في الاتصال بقاعدة البيانات';
            }
        } catch (Exception $e) {
            $error = 'خطأ في النظام. يرجى المحاولة مرة أخرى.';
            error_log('Login error: ' . $e->getMessage());
        }
    }
}

// التحقق من تذكرني عند تحميل الصفحة
if (!isset($_SESSION['logged_in']) && isset($_COOKIE['remember_token'])) {
    try {
        $database = new Database();
        $db = $database->getConnection();
        
        if ($db) {
            $stmt = $db->prepare("
                SELECT u.id, u.name, u.email, u.role, u.avatar 
                FROM users u 
                JOIN user_sessions s ON u.id = s.user_id 
                WHERE s.session_token = ? AND s.expires_at > NOW() AND u.status = 'active'
            ");
            $stmt->execute([$_COOKIE['remember_token']]);
            
            if ($userData = $stmt->fetch()) {
                // تسجيل دخول تلقائي
                $_SESSION['user_id'] = $userData['id'];
                $_SESSION['user_name'] = $userData['name'];
                $_SESSION['user_email'] = $userData['email'];
                $_SESSION['user_role'] = $userData['role'];
                $_SESSION['user_avatar'] = $userData['avatar'] ?? 'assets/images/default-avatar.png';
                $_SESSION['logged_in'] = true;
                $_SESSION['login_time'] = time();
                
                header('Location: dashboard.php');
                exit();
            } else {
                // توكن غير صالح - حذف الكوكي
                setcookie('remember_token', '', time() - 3600, '/');
            }
        }
    } catch (Exception $e) {
        error_log('Remember me error: ' . $e->getMessage());
        setcookie('remember_token', '', time() - 3600, '/');
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تسجيل الدخول - Xfera Media</title>
    <meta name="description" content="نظام إدارة العمليات المتكامل من Xfera Media">
    <meta name="keywords" content="إدارة, مشاريع, موظفين, نظام">
    
    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="assets/images/favicon.ico">
    
    <!-- CSS -->
    <link rel="stylesheet" href="assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;600;700&family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    
    <!-- Preload critical resources -->
    <link rel="preload" href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;600;700" as="style">
</head>
<body>
    <div class="login-container">
        <div class="login-card">
            <div class="login-header">
                <div class="logo">
                    <i class="fas fa-building"></i>
                </div>
                <h1>نظام إدارة العمليات</h1>
                <p>مرحباً بك في نظام Xfera Media المتكامل</p>
            </div>
            
            <?php if (!empty($error)): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-triangle"></i>
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($success)): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i>
                    <?php echo htmlspecialchars($success); ?>
                    <div class="loading-spinner" style="margin-top: 10px;">
                        <i class="fas fa-spinner fa-spin"></i>
                        جاري التوجيه لوحة التحكم...
                    </div>
                </div>
            <?php endif; ?>
            
            <form method="POST" class="login-form" id="loginForm" novalidate>
                <div class="form-group">
                    <label for="email">البريد الإلكتروني</label>
                    <input 
                        type="email" 
                        id="email" 
                        name="email" 
                        required 
                        value="<?php echo htmlspecialchars($email); ?>"
                        placeholder="example@xferamedia.com"
                        autocomplete="email"
                        autofocus
                    >
                    <i class="fas fa-envelope"></i>
                </div>
                
                <div class="form-group">
                    <label for="password">كلمة المرور</label>
                    <input 
                        type="password" 
                        id="password" 
                        name="password" 
                        required
                        placeholder="••••••••"
                        autocomplete="current-password"
                        minlength="6"
                    >
                    <i class="fas fa-lock"></i>
                    <button type="button" class="password-toggle" onclick="togglePassword()">
                        <i class="fas fa-eye" id="passwordToggleIcon"></i>
                    </button>
                </div>
                
                <div class="form-options">
                    <label class="remember-me">
                        <input type="checkbox" name="remember" id="remember">
                        <span>تذكرني (30 يوم)</span>
                    </label>
                    <a href="#" class="forgot-password" onclick="showForgotPassword()">نسيت كلمة المرور؟</a>
                </div>
                
                <button type="submit" class="login-btn" id="loginBtn">
                    <span>تسجيل الدخول</span>
                    <i class="fas fa-arrow-left"></i>
                </button>
                
               
            </form>
            
            <div class="login-footer">
                <p>&copy; 2024 Xfera Media - جميع الحقوق محفوظة</p>
                <div style="margin-top: 10px;">
                    <a href="#" style="color: #666; text-decoration: none; margin: 0 10px;">الشروط والأحكام</a>
                    <a href="#" style="color: #666; text-decoration: none; margin: 0 10px;">سياسة الخصوصية</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Loading Overlay -->
    <div id="loadingOverlay" class="loading-overlay" style="display: none;">
        <div class="loading-content">
            <div class="loading-spinner">
                <i class="fas fa-spinner fa-spin"></i>
            </div>
            <p>جاري تسجيل الدخول...</p>
        </div>
    </div>

    <script>
        // Form validation and enhancement
        document.addEventListener('DOMContentLoaded', function() {
            const form = document.getElementById('loginForm');
            const emailInput = document.getElementById('email');
            const passwordInput = document.getElementById('password');
            const loginBtn = document.getElementById('loginBtn');
            
            // Real-time validation
            emailInput.addEventListener('input', validateEmail);
            passwordInput.addEventListener('input', validatePassword);
            
            // Form submission
            form.addEventListener('submit', function(e) {
                if (!validateForm()) {
                    e.preventDefault();
                    return false;
                }
                
                showLoading();
            });
            
            // Auto-focus first empty field
            if (!emailInput.value) {
                emailInput.focus();
            } else if (!passwordInput.value) {
                passwordInput.focus();
            }
            
            // Remove alerts after 5 seconds
            setTimeout(function() {
                const alerts = document.querySelectorAll('.alert');
                alerts.forEach(alert => {
                    if (!alert.classList.contains('alert-success')) {
                        alert.style.opacity = '0';
                        setTimeout(() => alert.remove(), 300);
                    }
                });
            }, 5000);
        });
        
        function validateEmail() {
            const email = document.getElementById('email');
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            
            clearError(email);
            
            if (email.value.trim() === '') {
                showError(email, 'البريد الإلكتروني مطلوب');
                return false;
            } else if (!emailRegex.test(email.value)) {
                showError(email, 'البريد الإلكتروني غير صحيح');
                return false;
            }
            
            return true;
        }
        
        function validatePassword() {
            const password = document.getElementById('password');
            
            clearError(password);
            
            if (password.value === '') {
                showError(password, 'كلمة المرور مطلوبة');
                return false;
            } else if (password.value.length < 6) {
                showError(password, 'كلمة المرور يجب أن تكون 6 أحرف على الأقل');
                return false;
            }
            
            return true;
        }
        
        function validateForm() {
            return validateEmail() && validatePassword();
        }
        
        function showError(field, message) {
            field.classList.add('error');
            
            // Remove existing error
            const existingError = field.parentNode.querySelector('.error-message');
            if (existingError) {
                existingError.remove();
            }
            
            // Add new error
            const errorDiv = document.createElement('div');
            errorDiv.className = 'error-message';
            errorDiv.textContent = message;
            field.parentNode.appendChild(errorDiv);
        }
        
        function clearError(field) {
            field.classList.remove('error');
            const errorMessage = field.parentNode.querySelector('.error-message');
            if (errorMessage) {
                errorMessage.remove();
            }
        }
        
        function showLoading() {
            const loginBtn = document.getElementById('loginBtn');
            const overlay = document.getElementById('loadingOverlay');
            
            loginBtn.disabled = true;
            loginBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري تسجيل الدخول...';
            overlay.style.display = 'flex';
        }
        
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const toggleIcon = document.getElementById('passwordToggleIcon');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleIcon.className = 'fas fa-eye-slash';
            } else {
                passwordInput.type = 'password';
                toggleIcon.className = 'fas fa-eye';
            }
        }
        
        function fillDemoAccount(type) {
            const emailInput = document.getElementById('email');
            const passwordInput = document.getElementById('password');
            
            if (type === 'admin') {
                emailInput.value = 'admin@xferamedia.com';
                passwordInput.value = '123456789';
            } else if (type === 'employee') {
                emailInput.value = 'fatima@xferamedia.com';
                passwordInput.value = '123456789';
            }
            
            // Clear any validation errors
            clearError(emailInput);
            clearError(passwordInput);
            
            // Focus submit button
            document.getElementById('loginBtn').focus();
        }
        
        function showForgotPassword() {
            alert('ميزة استرداد كلمة المرور ستتوفر قريباً.\n\nللحصول على المساعدة، يرجى التواصل مع مدير النظام.');
        }
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Ctrl + Enter to submit
            if (e.ctrlKey && e.key === 'Enter') {
                document.getElementById('loginForm').dispatchEvent(new Event('submit'));
            }
        });
        
        // Performance monitoring
        window.addEventListener('load', function() {
            console.log('✅ Login page loaded successfully');
        });
    </script>
    
    <style>
        /* Additional styles for login page */
        .form-group {
            position: relative;
        }
        
        .password-toggle {
            position: absolute;
            left: 45px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--gray-500);
            cursor: pointer;
            padding: 5px;
            margin-top: 12px;
            z-index: 10;
        }
        
        .password-toggle:hover {
            color: var(--primary-color);
        }
        
        .form-group.error input {
            border-color: var(--danger-color);
            box-shadow: 0 0 0 3px rgba(229, 57, 53, 0.1);
        }
        
        .error-message {
            color: var(--danger-color);
            font-size: 12px;
            margin-top: 5px;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .error-message::before {
            content: '\f071';
            font-family: 'Font Awesome 6 Free';
            font-weight: 900;
        }
        
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.8);
            display: flex;
            justify-content: center;
            align-items: center;
            z-index: 10000;
            backdrop-filter: blur(5px);
        }
        
        .loading-content {
            text-align: center;
            color: white;
        }
        
        .loading-spinner {
            font-size: 2rem;
            margin-bottom: 15px;
        }
        
        .loading-spinner i {
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        .demo-accounts .btn-sm {
            padding: 6px 12px;
            font-size: 12px;
            border-radius: 4px;
        }
        
        /* Enhanced animations */
        .login-card {
            animation: fadeInUp 0.6s ease;
        }
        
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .form-group input:focus {
            animation: focusGlow 0.3s ease;
        }
        
        @keyframes focusGlow {
            from {
                box-shadow: 0 0 0 0 rgba(229, 57, 53, 0.3);
            }
            to {
                box-shadow: 0 0 0 3px rgba(229, 57, 53, 0.1);
            }
        }
        
        /* Responsive improvements */
        @media (max-width: 480px) {
            .login-card {
                padding: 30px 20px;
                margin: 20px;
            }
            
            .demo-accounts {
                margin-top: 15px;
                padding: 12px;
            }
            
            .demo-accounts .btn-sm {
                font-size: 11px;
                padding: 5px 10px;
            }
        }
        
        /* Dark mode support */
        @media (prefers-color-scheme: dark) {
            .demo-accounts {
                background: #2a2a2a;
                border: 1px solid #444;
            }
            
            .demo-accounts p {
                color: #ccc;
            }
        }
        
        /* Print styles */
        @media print {
            .login-container {
                display: none;
            }
        }
        
        /* High contrast mode */
        @media (prefers-contrast: high) {
            .login-card {
                border: 2px solid #000;
            }
            
            .form-group input {
                border-width: 2px;
            }
            
            .login-btn {
                border: 2px solid #000;
            }
        }
    </style>
</body>
</html>