<?php
// ملف: includes/permissions.php - نظام إدارة الصلاحيات مُصحح

class PermissionManager {
    private $userRole;
    private $userId;
    
    public function __construct($userRole, $userId) {
        $this->userRole = $userRole;
        $this->userId = $userId;
    }
    
    // صلاحيات المشاريع
    public function canViewAllProjects() {
        return in_array($this->userRole, ['super_admin', 'admin']);
    }
    
    public function canCreateProject() {
        return in_array($this->userRole, ['super_admin', 'admin']);
    }
    
    public function canEditProject() {
        return in_array($this->userRole, ['super_admin', 'admin']);
    }
    
    public function canDeleteProject() {
        return $this->userRole == 'super_admin';
    }
    
    // صلاحيات المهام
    public function canViewAllTasks() {
        return in_array($this->userRole, ['super_admin', 'admin']);
    }
    
    public function canCreateTask() {
        return in_array($this->userRole, ['super_admin', 'admin']);
    }
    
    public function canEditTask($taskAssignedTo = null) {
        if (in_array($this->userRole, ['super_admin', 'admin'])) {
            return true;
        }
        return $this->userRole == 'employee' && $taskAssignedTo == $this->userId;
    }
    
    public function canDeleteTask() {
        return in_array($this->userRole, ['super_admin', 'admin']);
    }
    
    // صلاحيات الموظفين
    public function canViewAllEmployees() {
        return in_array($this->userRole, ['super_admin', 'admin']);
    }
    
    public function canCreateEmployee() {
        return in_array($this->userRole, ['super_admin', 'admin']);
    }
    
    public function canEditEmployee($employeeId = null) {
        if ($this->userRole == 'super_admin') {
            return true;
        }
        if ($this->userRole == 'admin') {
            return true;
        }
        return $this->userRole == 'employee' && $employeeId == $this->userId;
    }
    
    public function canDeleteEmployee() {
        return $this->userRole == 'super_admin';
    }
    
    // صلاحيات العملاء (Clients) - إضافة الدوال المطلوبة
    public function canViewClients() {
        return in_array($this->userRole, ['super_admin', 'admin', 'sales']);
    }
    
    public function canCreateClient() {
        return in_array($this->userRole, ['super_admin', 'admin', 'sales']);
    }
    
    public function canEditClient() {
        return in_array($this->userRole, ['super_admin', 'admin', 'sales']);
    }
    
    public function canDeleteClient() {
        return in_array($this->userRole, ['super_admin', 'admin']);
    }
    
    // صلاحيات العملاء المحتملين (Leads)
    public function canViewLeads() {
        return in_array($this->userRole, ['super_admin', 'admin', 'sales']);
    }
    
    public function canCreateLead() {
        return in_array($this->userRole, ['super_admin', 'admin', 'sales']);
    }
    
    public function canEditLead() {
        return in_array($this->userRole, ['super_admin', 'admin', 'sales']);
    }
    
    public function canDeleteLead() {
        return in_array($this->userRole, ['super_admin', 'admin']);
    }
    
    // صلاحيات الرواتب والمصاريف
    public function canViewPayroll() {
        return in_array($this->userRole, ['super_admin', 'admin', 'hr']);
    }
    
    public function canManagePayroll() {
        return in_array($this->userRole, ['super_admin', 'hr']);
    }
    
    public function canViewOwnPayroll($employeeId) {
        return $employeeId == $this->userId;
    }
    
    // صلاحيات التقارير
    public function canViewAllReports() {
        return in_array($this->userRole, ['super_admin', 'admin']);
    }
    
    public function canViewBasicReports() {
        return true;
    }
    
    // صلاحيات النظام
    public function canAccessSettings() {
        return $this->userRole == 'super_admin';
    }
    
    public function canViewAuditLogs() {
        return in_array($this->userRole, ['super_admin', 'admin']);
    }
    
    // قائمة الصفحات المسموح بها حسب الدور
    public function getAllowedPages() {
        $commonPages = ['dashboard.php', 'profile.php', 'logout.php'];
        
        switch ($this->userRole) {
            case 'super_admin':
                return array_merge($commonPages, [
                    'projects.php', 'employees.php', 'tasks.php', 'reports.php',
                    'leads.php', 'clients.php', 'payroll.php', 'settings.php', 'audit-logs.php'
                ]);
                
            case 'admin':
                return array_merge($commonPages, [
                    'projects.php', 'employees.php', 'tasks.php', 'reports.php',
                    'leads.php', 'clients.php', 'audit-logs.php'
                ]);
                
            case 'hr':
                return array_merge($commonPages, [
                    'employees.php', 'payroll.php', 'reports.php'
                ]);
                
            case 'sales':
                return array_merge($commonPages, [
                    'leads.php', 'clients.php', 'reports.php'
                ]);
                
            case 'employee':
            default:
                return array_merge($commonPages, [
                    'tasks.php', 'my-projects.php'
                ]);
        }
    }
    
    // فحص الصلاحية للصفحة الحالية
    public function hasPageAccess($currentPage) {
        $allowedPages = $this->getAllowedPages();
        return in_array($currentPage, $allowedPages);
    }
}

// دالة مساعدة للحصول على مدير الصلاحيات
function getPermissionManager() {
    if (!isset($_SESSION['user_role']) || !isset($_SESSION['user_id'])) {
        return null;
    }
    return new PermissionManager($_SESSION['user_role'], $_SESSION['user_id']);
}

// فحص الصلاحية وإعادة التوجيه إذا لزم الأمر
function checkPagePermission($currentPage) {
    $pm = getPermissionManager();
    if (!$pm || !$pm->hasPageAccess($currentPage)) {
        // استخدام JavaScript للتوجيه بدلاً من header
        echo '<script>window.location.href = "dashboard.php?error=access_denied";</script>';
        exit();
    }
}

// دالة مساعدة لعرض عناصر الواجهة حسب الصلاحية
function showIfAllowed($permission, $content) {
    $pm = getPermissionManager();
    if ($pm && method_exists($pm, $permission) && $pm->$permission()) {
        echo $content;
    }
}
?>