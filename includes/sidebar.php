<?php
// تضمين نظام الصلاحيات
require_once __DIR__ . '/permissions.php';

$pm = getPermissionManager();
$userRole = $_SESSION['user_role'] ?? 'employee';
$currentPage = basename($_SERVER['PHP_SELF']);

// فحص صلاحية الصفحة الحالية
checkPagePermission($currentPage);
?>

<aside class="sidebar">
    <div class="sidebar-header">
        <div class="logo">
            <i class="fas fa-building"></i>
        </div>
        <h2>Xfera Media</h2>
        <div class="user-role-badge role-<?php echo $userRole; ?>">
            <?php 
            $roleNames = [
                'super_admin' => 'مدير عام',
                'admin' => 'مدير',
                'hr' => 'موارد بشرية',
                'sales' => 'مبيعات',
                'employee' => 'موظف'
            ];
            echo $roleNames[$userRole] ?? 'موظف';
            ?>
        </div>
    </div>
    
    <nav class="sidebar-nav">
        <ul class="sidebar-menu">
            <!-- لوحة التحكم - متاحة للجميع -->
            <li class="<?php echo $currentPage == 'dashboard.php' ? 'active' : ''; ?>">
                <a href="dashboard.php">
                    <i class="fas fa-home"></i>
                    <span>الرئيسية</span>
                </a>
            </li>
            
            <!-- المشاريع - للمديرين فقط -->
            <?php if ($pm && $pm->canViewAllProjects()): ?>
            <li class="<?php echo $currentPage == 'projects.php' ? 'active' : ''; ?>">
                <a href="projects.php">
                    <i class="fas fa-project-diagram"></i>
                    <span>المشاريع</span>
                </a>
            </li>
            <?php endif; ?>
            
            <!-- المهام -->
            <li class="<?php echo $currentPage == 'tasks.php' ? 'active' : ''; ?>">
                <a href="tasks.php">
                    <i class="fas fa-tasks"></i>
                    <span>المهام</span>
                    <?php if ($userRole == 'employee'): ?>
                        <small>(مهامي)</small>
                    <?php endif; ?>
                </a>
            </li>
            
            <!-- الموظفين - للمديرين والموارد البشرية -->
            <?php if ($pm && ($pm->canViewAllEmployees() || $userRole == 'hr')): ?>
            <li class="<?php echo $currentPage == 'employees.php' ? 'active' : ''; ?>">
                <a href="employees.php">
                    <i class="fas fa-users"></i>
                    <span>الموظفين</span>
                </a>
            </li>
            <?php endif; ?>
            
            <!-- العملاء المحتملين - للمبيعات والمديرين -->
            <?php if ($pm && $pm->canViewLeads()): ?>
            <li class="<?php echo $currentPage == 'leads.php' ? 'active' : ''; ?>">
                <a href="leads.php">
                    <i class="fas fa-handshake"></i>
                    <span>العملاء المحتملين</span>
                </a>
            </li>
            <?php endif; ?>

            <!-- العملاء - للمديرين والمدير العام والمبيعات -->
<?php if ($pm->canViewClients()): ?>
<li class="<?php echo $currentPage === 'clients.php' ? 'active' : ''; ?>">
    <a href="clients.php">
        <i class="fas fa-user-friends"></i>
        <span>العملاء</span>
    </a>
</li>
<?php endif; ?>

            
            <!-- الرواتب - للموارد البشرية والمدير العام -->
            <?php if ($pm && ($pm->canViewPayroll() || $pm->canManagePayroll())): ?>
            <li class="<?php echo $currentPage == 'payroll.php' ? 'active' : ''; ?>">
                <a href="payroll.php">
                    <i class="fas fa-money-bill-wave"></i>
                    <span>الرواتب والمصاريف</span>
                </a>
            </li>
            <?php endif; ?>
            
            <!-- التقارير -->
            <?php if ($pm && ($pm->canViewAllReports() || $pm->canViewBasicReports())): ?>
            <li class="<?php echo $currentPage == 'reports.php' ? 'active' : ''; ?>">
                <a href="reports.php">
                    <i class="fas fa-chart-bar"></i>
                    <span>التقارير</span>
                </a>
            </li>
            <?php endif; ?>
            
            <!-- قسم الموظف -->
            <?php if ($userRole == 'employee'): ?>
            <li class="menu-divider">
                <span>منطقتي الشخصية</span>
            </li>
            <li class="<?php echo $currentPage == 'my-profile.php' ? 'active' : ''; ?>">
                <a href="my-profile.php">
                    <i class="fas fa-user"></i>
                    <span>ملفي الشخصي</span>
                </a>
            </li>
            <li class="<?php echo $currentPage == 'my-payroll.php' ? 'active' : ''; ?>">
                <a href="my-payroll.php">
                    <i class="fas fa-receipt"></i>
                    <span>راتبي</span>
                </a>
            </li>
            <?php endif; ?>
            
            <!-- إعدادات النظام - للمدير العام فقط -->
            <?php if ($pm && $pm->canAccessSettings()): ?>
            <li class="menu-divider">
                <span>إدارة النظام</span>
            </li>
            <li class="<?php echo $currentPage == 'settings.php' ? 'active' : ''; ?>">
                <a href="settings.php">
                    <i class="fas fa-cog"></i>
                    <span>إعدادات النظام</span>
                </a>
            </li>
            <li class="<?php echo $currentPage == 'audit-logs.php' ? 'active' : ''; ?>">
                <a href="audit-logs.php">
                    <i class="fas fa-history"></i>
                    <span>سجل العمليات</span>
                </a>
            </li>
            <?php endif; ?>
        </ul>
    </nav>
    
    <!-- معلومات المستخدم في أسفل الشريط الجانبي -->
    <div class="sidebar-footer">
        <div class="user-quick-info">
            <div class="user-avatar-small">
                <i class="fas fa-user"></i>
            </div>
            <div class="user-details-small">
                <span class="user-name-small"><?php echo htmlspecialchars($_SESSION['user_name']); ?></span>
                <span class="last-login">
                    آخر دخول: <?php echo date('H:i'); ?>
                </span>
            </div>
        </div>
        <div class="quick-actions">
            <a href="profile.php" title="الملف الشخصي">
                <i class="fas fa-user-edit"></i>
            </a>
            <a href="logout.php" title="تسجيل الخروج">
                <i class="fas fa-sign-out-alt"></i>
            </a>
        </div>
    </div>
</aside>

<style>
/* إضافات CSS للشريط الجانبي المحدث */
.user-role-badge {
    padding: 4px 8px;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 600;
    text-align: center;
    margin-top: 10px;
}

.role-super_admin {
    background: rgba(156, 39, 176, 0.1);
    color: #9c27b0;
    border: 1px solid rgba(156, 39, 176, 0.2);
}

.role-admin {
    background: rgba(25, 118, 210, 0.1);
    color: #1976d2;
    border: 1px solid rgba(25, 118, 210, 0.2);
}

.role-hr {
    background: rgba(67, 160, 71, 0.1);
    color: #43a047;
    border: 1px solid rgba(67, 160, 71, 0.2);
}

.role-sales {
    background: rgba(251, 140, 0, 0.1);
    color: #fb8c00;
    border: 1px solid rgba(251, 140, 0, 0.2);
}

.role-employee {
    background: rgba(96, 125, 139, 0.1);
    color: #607d8b;
    border: 1px solid rgba(96, 125, 139, 0.2);
}

.menu-divider {
    display: block;
    padding: 15px 20px 5px;
    color: var(--gray-500);
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    border-top: 1px solid var(--gray-200);
    margin-top: 10px;
    cursor: default;
}

.menu-divider:first-child {
    border-top: none;
    margin-top: 0;
}

.sidebar-menu a small {
    font-size: 10px;
    opacity: 0.7;
    display: block;
    margin-top: 2px;
}

.sidebar-footer {
    position: absolute;
    bottom: 0;
    left: 0;
    right: 0;
    background: var(--white);
    border-top: 1px solid var(--gray-200);
    padding: 15px 20px;
}

.user-quick-info {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 10px;
}

.user-avatar-small {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    background: var(--primary-color);
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--white);
    font-size: 14px;
}

.user-details-small {
    flex: 1;
}

.user-name-small {
    display: block;
    font-weight: 600;
    font-size: 13px;
    color: var(--gray-800);
    line-height: 1.2;
}

.last-login {
    display: block;
    font-size: 11px;
    color: var(--gray-500);
    margin-top: 2px;
}

.quick-actions {
    display: flex;
    justify-content: center;
    gap: 15px;
}

.quick-actions a {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    border-radius: 50%;
    color: var(--gray-600);
    transition: var(--transition);
    text-decoration: none;
}

.quick-actions a:hover {
    background: var(--gray-100);
    color: var(--primary-color);
}

/* تحسينات للاستجابة */
@media (max-width: 768px) {
    .sidebar {
        transform: translateX(-100%);
        transition: var(--transition);
    }
    
    .sidebar.active {
        transform: translateX(0);
    }
    
    .sidebar-footer {
        position: relative;
    }
}

/* تحسين نظام الألوان */
.sidebar {
    background: linear-gradient(180deg, var(--white) 0%, #f8f9fa 100%);
}

.sidebar-header {
    background: linear-gradient(135deg, var(--primary-color), var(--primary-light));
    color: var(--white);
}

.sidebar-header .logo {
    background: rgba(255, 255, 255, 0.2);
    backdrop-filter: blur(10px);
}

.sidebar-header h2 {
    color: var(--white);
}

/* تأثيرات التفاعل المحسنة */
.sidebar-menu a {
    position: relative;
    overflow: hidden;
}

.sidebar-menu a::before {
    content: '';
    position: absolute;
    top: 0;
    right: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(229, 57, 53, 0.1), transparent);
    transition: right 0.5s ease;
}

.sidebar-menu a:hover::before {
    right: 100%;
}

.sidebar-menu li.active a {
    background: linear-gradient(135deg, var(--primary-color), var(--primary-light));
    color: var(--white);
    box-shadow: 0 4px 15px rgba(229, 57, 53, 0.3);
}

/* إضافة مؤشر للعناصر النشطة */
.sidebar-menu li.active a::after {
    content: '';
    position: absolute;
    right: 0;
    top: 0;
    height: 100%;
    width: 4px;
    background: var(--white);
    box-shadow: 0 0 10px rgba(255, 255, 255, 0.5);
}

/* تحسين الطباعة */
@media print {
    .sidebar {
        display: none;
    }
}

/* وضع الألوان الداكنة */
@media (prefers-color-scheme: dark) {
    .sidebar {
        background: linear-gradient(180deg, #2a2a2a 0%, #1e1e1e 100%);
        border-right: 1px solid #444;
    }
    
    .sidebar-footer {
        background: #2a2a2a;
        border-top-color: #444;
    }
    
    .menu-divider {
        color: #888;
        border-top-color: #444;
    }
}
</style>