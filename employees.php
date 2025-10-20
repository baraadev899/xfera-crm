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

$message = '';
$messageType = '';

// إنشاء اتصال قاعدة البيانات
$database = new Database();
$db = $database->getConnection();
$userObj = new User($db);

// معالجة الإجراءات
if ($_POST) {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'create':
                $userData = [
                    'name' => $_POST['name'],
                    'email' => $_POST['email'],
                    'password' => $_POST['password'],
                    'role' => $_POST['role'],
                    'department' => $_POST['department'],
                    'phone' => $_POST['phone'],
                    'avatar' => 'assets/images/default-avatar.png',
                    'status' => 'active'
                ];
                
                $result = $userObj->create($userData);
                $message = $result['message'];
                $messageType = $result['success'] ? 'success' : 'error';
                break;
                
            case 'update':
                $userData = [
                    'name' => $_POST['name'],
                    'email' => $_POST['email'],
                    'role' => $_POST['role'],
                    'department' => $_POST['department'],
                    'phone' => $_POST['phone'],
                    'status' => $_POST['status']
                ];
                
                if (!empty($_POST['password'])) {
                    $userData['password'] = $_POST['password'];
                }
                
                $result = $userObj->update($_POST['id'], $userData);
                $message = $result['message'];
                $messageType = $result['success'] ? 'success' : 'error';
                break;
                
            case 'delete':
                $result = $userObj->delete($_POST['id']);
                $message = $result['message'];
                $messageType = $result['success'] ? 'success' : 'error';
                break;
        }
    }
}

// جلب جميع الموظفين
try {
    $employees = $userObj->getAll();
} catch (Exception $e) {
    $employees = [];
    $message = 'خطأ في جلب بيانات الموظفين: ' . $e->getMessage();
    $messageType = 'error';
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>الموظفين - Xfera Media</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;600;700&family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="dashboard-container">
        <?php include 'includes/sidebar.php'; ?>

        <!-- Main Content -->
        <main class="main-content">
            <?php include 'includes/header.php'; ?>

            <!-- Employees Content -->
            <div class="dashboard-content">
                <?php if ($message): ?>
                    <div class="alert alert-<?php echo $messageType; ?>">
                        <i class="fas fa-<?php echo $messageType == 'success' ? 'check-circle' : 'exclamation-triangle'; ?>"></i>
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php endif; ?>

                <div class="page-header">
                    <h1>إدارة الموظفين</h1>
                    <button class="btn btn-primary" onclick="openModal('addModal')">
                        <i class="fas fa-user-plus"></i>
                        إضافة موظف جديد
                    </button>
                </div>

                <div class="table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>الاسم</th>
                                <th>البريد الإلكتروني</th>
                                <th>القسم</th>
                                <th>الدور</th>
                                <th>الهاتف</th>
                                <th>تاريخ التوظيف</th>
                                <th>الحالة</th>
                                <th>الإجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($employees)): ?>
                                <tr>
                                    <td colspan="8" class="text-center">لا توجد بيانات موظفين</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($employees as $employee): ?>
                                    <tr>
                                        <td>
                                            <div class="employee-info">
                                                <div class="employee-avatar">
                                                    <i class="fas fa-user"></i>
                                                </div>
                                                <span><?php echo htmlspecialchars($employee['name']); ?></span>
                                            </div>
                                        </td>
                                        <td><?php echo htmlspecialchars($employee['email']); ?></td>
                                        <td><?php echo htmlspecialchars($employee['department'] ?? 'غير محدد'); ?></td>
                                        <td>
                                            <span class="role-badge role-<?php echo $employee['role']; ?>">
                                                <?php 
                                                $roles = [
                                                    'super_admin' => 'مدير عام',
                                                    'admin' => 'مدير',
                                                    'employee' => 'موظف'
                                                ];
                                                echo $roles[$employee['role']] ?? $employee['role']; 
                                                ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($employee['phone'] ?? 'غير محدد'); ?></td>
                                        <td><?php echo date('Y/m/d', strtotime($employee['created_at'])); ?></td>
                                        <td>
                                            <span class="status status-<?php echo $employee['status']; ?>">
                                                <?php 
                                                $statuses = [
                                                    'active' => 'نشط',
                                                    'inactive' => 'غير نشط',
                                                    'deleted' => 'محذوف'
                                                ];
                                                echo $statuses[$employee['status']] ?? $employee['status']; 
                                                ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="action-buttons">
                                                <button class="btn btn-secondary btn-sm" title="عرض" onclick="viewEmployee(<?php echo $employee['id']; ?>)">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                                <button class="btn btn-primary btn-sm" title="تعديل" onclick="editEmployee(<?php echo htmlspecialchars(json_encode($employee)); ?>)">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <?php if ($employee['id'] != $_SESSION['user_id']): ?>
                                                <button class="btn btn-danger btn-sm" title="حذف" onclick="deleteEmployee(<?php echo $employee['id']; ?>, '<?php echo htmlspecialchars($employee['name']); ?>')">
                                                    <i class="fas fa-trash"></i>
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
            </div>
        </main>
    </div>

    <!-- Add Employee Modal -->
    <div id="addModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('addModal')">&times;</span>
            <h2>إضافة موظف جديد</h2>
            <form method="POST" id="addForm">
                <input type="hidden" name="action" value="create">
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="add_name">الاسم الكامل</label>
                        <input type="text" id="add_name" name="name" required>
                    </div>
                    <div class="form-group">
                        <label for="add_email">البريد الإلكتروني</label>
                        <input type="email" id="add_email" name="email" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="add_password">كلمة المرور</label>
                        <input type="password" id="add_password" name="password" required>
                    </div>
                    <div class="form-group">
                        <label for="add_phone">رقم الهاتف</label>
                        <input type="text" id="add_phone" name="phone">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="add_role">الدور</label>
                        <select id="add_role" name="role" required>
                            <option value="employee">موظف</option>
                            <option value="admin">مدير</option>
                            <?php if ($_SESSION['user_role'] == 'super_admin'): ?>
                            <option value="super_admin">مدير عام</option>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="add_department">القسم</label>
                        <input type="text" id="add_department" name="department">
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('addModal')">إلغاء</button>
                    <button type="submit" class="btn btn-primary">إضافة</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Employee Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('editModal')">&times;</span>
            <h2>تعديل بيانات الموظف</h2>
            <form method="POST" id="editForm">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" id="edit_id">
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_name">الاسم الكامل</label>
                        <input type="text" id="edit_name" name="name" required>
                    </div>
                    <div class="form-group">
                        <label for="edit_email">البريد الإلكتروني</label>
                        <input type="email" id="edit_email" name="email" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_password">كلمة المرور الجديدة (اختياري)</label>
                        <input type="password" id="edit_password" name="password">
                    </div>
                    <div class="form-group">
                        <label for="edit_phone">رقم الهاتف</label>
                        <input type="text" id="edit_phone" name="phone">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_role">الدور</label>
                        <select id="edit_role" name="role" required>
                            <option value="employee">موظف</option>
                            <option value="admin">مدير</option>
                            <?php if ($_SESSION['user_role'] == 'super_admin'): ?>
                            <option value="super_admin">مدير عام</option>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="edit_department">القسم</label>
                        <input type="text" id="edit_department" name="department">
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="edit_status">الحالة</label>
                    <select id="edit_status" name="status" required>
                        <option value="active">نشط</option>
                        <option value="inactive">غير نشط</option>
                    </select>
                </div>
                
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('editModal')">إلغاء</button>
                    <button type="submit" class="btn btn-primary">حفظ التغييرات</button>
                </div>
            </form>
        </div>
    </div>

    <script src="assets/js/dashboard.js"></script>
    <script>
        // Modal functions
        function openModal(modalId) {
            document.getElementById(modalId).style.display = 'block';
        }
        
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }
        
        // Edit employee function
        function editEmployee(employee) {
            document.getElementById('edit_id').value = employee.id;
            document.getElementById('edit_name').value = employee.name;
            document.getElementById('edit_email').value = employee.email;
            document.getElementById('edit_phone').value = employee.phone || '';
            document.getElementById('edit_role').value = employee.role;
            document.getElementById('edit_department').value = employee.department || '';
            document.getElementById('edit_status').value = employee.status;
            openModal('editModal');
        }
        
        // Delete employee function
        function deleteEmployee(id, name) {
            if (confirm(`هل تريد حذف الموظف "${name}"؟\nهذا الإجراء لا يمكن التراجع عنه.`)) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="${id}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        // View employee function
        function viewEmployee(id) {
            // هنا يمكن إضافة صفحة عرض تفاصيل الموظف
            alert('عرض تفاصيل الموظف - سيتم تطوير هذه الوظيفة قريباً');
        }
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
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
    </script>
    
    <style>
        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }
        
        .modal-content {
            background-color: white;
            margin: 5% auto;
            padding: 30px;
            border-radius: 8px;
            width: 80%;
            max-width: 600px;
            position: relative;
        }
        
        .close {
            color: #aaa;
            float: left;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
            position: absolute;
            left: 20px;
            top: 15px;
        }
        
        .close:hover {
            color: black;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .form-group {
            display: flex;
            flex-direction: column;
        }
        
        .form-group label {
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--gray-700);
        }
        
        .form-group input,
        .form-group select {
            padding: 12px;
            border: 2px solid var(--gray-300);
            border-radius: var(--border-radius);
            font-size: 14px;
        }
        
        .form-group input:focus,
        .form-group select:focus {
            outline: none;
            border-color: var(--primary-color);
        }
        
        .form-actions {
            display: flex;
            gap: 15px;
            justify-content: flex-end;
            margin-top: 30px;
        }
        
        .role-badge {
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
        }
        
        .role-super_admin {
            background: rgba(156, 39, 176, 0.1);
            color: #9c27b0;
        }
        
        .role-admin {
            background: rgba(25, 118, 210, 0.1);
            color: #1976d2;
        }
        
        .role-employee {
            background: rgba(67, 160, 71, 0.1);
            color: #43a047;
        }
        
        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .modal-content {
                width: 95%;
                margin: 10% auto;
                padding: 20px;
            }
        }
    </style>
</body>
</html>