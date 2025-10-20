
<!-- Header -->
<header class="dashboard-header">
    <div class="header-actions">
        <button class="sidebar-toggle">
            <i class="fas fa-bars"></i>
        </button>
        <h1>
            <?php 
            $pageTitle = [
                'dashboard.php' => 'لوحة التحكم',
                'projects.php' => 'المشاريع',
                'employees.php' => 'الموظفين',
                'tasks.php' => 'المهام',
                'reports.php' => 'التقارير'
            ];
            echo $pageTitle[basename($_SERVER['PHP_SELF'])] ?? 'لوحة التحكم';
            ?>
        </h1>
    </div>
    
    <div class="user-menu">
        <div class="user-info">
            <img src="<?php echo htmlspecialchars($_SESSION['user_avatar'] ?? 'assets/images/default-avatar.png'); ?>" alt="User" class="user-avatar">
            <div class="user-details">
                <span class="user-name"><?php echo htmlspecialchars($_SESSION['user_name']); ?></span>
                <span class="user-role"><?php echo htmlspecialchars($_SESSION['user_role']); ?></span>
            </div>
        </div>
        <div class="dropdown">
            <button class="dropdown-toggle">
                <i class="fas fa-chevron-down"></i>
            </button>
            <div class="dropdown-menu">
                <a href="profile.php">الملف الشخصي</a>
                <a href="settings.php">الإعدادات</a>
                <hr>
                <a href="logout.php">تسجيل الخروج</a>
            </div>
        </div>
    </div>
</header>
