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

// معالجة الإجراءات
if ($_POST) {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'create':
                try {
                    $stmt = $db->prepare("
                        INSERT INTO projects (name, description, client_name, client_email, client_phone, 
                                            start_date, end_date, budget, status, priority, manager_id, created_by) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    
                    $result = $stmt->execute([
                        $_POST['name'],
                        $_POST['description'],
                        $_POST['client_name'],
                        $_POST['client_email'],
                        $_POST['client_phone'],
                        $_POST['start_date'],
                        $_POST['end_date'],
                        $_POST['budget'],
                        $_POST['status'],
                        $_POST['priority'],
                        $_POST['manager_id'],
                        $_SESSION['user_id']
                    ]);
                    
                    if ($result) {
                        $message = 'تم إنشاء المشروع بنجاح';
                        $messageType = 'success';
                        
                        // تسجيل النشاط
                        $userObj = new User($db);
                        $userObj->logActivity($_SESSION['user_id'], 'project_created', 'تم إنشاء مشروع جديد: ' . $_POST['name']);
                    } else {
                        $message = 'فشل في إنشاء المشروع';
                        $messageType = 'error';
                    }
                } catch (Exception $e) {
                    $message = 'خطأ في قاعدة البيانات: ' . $e->getMessage();
                    $messageType = 'error';
                }
                break;
                
            case 'update':
                try {
                    $stmt = $db->prepare("
                        UPDATE projects 
                        SET name = ?, description = ?, client_name = ?, client_email = ?, client_phone = ?,
                            start_date = ?, end_date = ?, budget = ?, status = ?, priority = ?, 
                            manager_id = ?, progress = ?
                        WHERE id = ?
                    ");
                    
                    $result = $stmt->execute([
                        $_POST['name'],
                        $_POST['description'],
                        $_POST['client_name'],
                        $_POST['client_email'],
                        $_POST['client_phone'],
                        $_POST['start_date'],
                        $_POST['end_date'],
                        $_POST['budget'],
                        $_POST['status'],
                        $_POST['priority'],
                        $_POST['manager_id'],
                        $_POST['progress'],
                        $_POST['id']
                    ]);
                    
                    if ($result) {
                        $message = 'تم تحديث المشروع بنجاح';
                        $messageType = 'success';
                        
                        // تسجيل النشاط
                        $userObj = new User($db);
                        $userObj->logActivity($_SESSION['user_id'], 'project_updated', 'تم تحديث المشروع: ' . $_POST['name']);
                    } else {
                        $message = 'فشل في تحديث المشروع';
                        $messageType = 'error';
                    }
                } catch (Exception $e) {
                    $message = 'خطأ في قاعدة البيانات: ' . $e->getMessage();
                    $messageType = 'error';
                }
                break;
                
            case 'delete':
                try {
                    // الحصول على اسم المشروع أولاً
                    $stmt = $db->prepare("SELECT name FROM projects WHERE id = ?");
                    $stmt->execute([$_POST['id']]);
                    $projectName = $stmt->fetchColumn();
                    
                    // حذف المشروع
                    $stmt = $db->prepare("DELETE FROM projects WHERE id = ?");
                    $result = $stmt->execute([$_POST['id']]);
                    
                    if ($result) {
                        $message = 'تم حذف المشروع بنجاح';
                        $messageType = 'success';
                        
                        // تسجيل النشاط
                        $userObj = new User($db);
                        $userObj->logActivity($_SESSION['user_id'], 'project_deleted', 'تم حذف المشروع: ' . $projectName);
                    } else {
                        $message = 'فشل في حذف المشروع';
                        $messageType = 'error';
                    }
                } catch (Exception $e) {
                    $message = 'خطأ في قاعدة البيانات: ' . $e->getMessage();
                    $messageType = 'error';
                }
                break;
        }
    }
}

// جلب جميع المشاريع
try {
    $stmt = $db->prepare("
        SELECT p.*, u.name as manager_name 
        FROM projects p 
        LEFT JOIN users u ON p.manager_id = u.id 
        ORDER BY p.created_at DESC
    ");
    $stmt->execute();
    $projects = $stmt->fetchAll();
} catch (Exception $e) {
    $projects = [];
    $message = 'خطأ في جلب بيانات المشاريع: ' . $e->getMessage();
    $messageType = 'error';
}

// جلب قائمة المديرين
try {
    $stmt = $db->prepare("SELECT id, name FROM users WHERE role IN ('admin', 'super_admin') AND status = 'active'");
    $stmt->execute();
    $managers = $stmt->fetchAll();
} catch (Exception $e) {
    $managers = [];
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>المشاريع - Xfera Media</title>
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

            <!-- Projects Content -->
            <div class="dashboard-content">
                <?php if ($message): ?>
                    <div class="alert alert-<?php echo $messageType; ?>">
                        <i class="fas fa-<?php echo $messageType == 'success' ? 'check-circle' : 'exclamation-triangle'; ?>"></i>
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php endif; ?>

                <div class="page-header">
                    <h1>إدارة المشاريع</h1>
                    <div class="header-actions">
                        <div class="search-box">
                            <input type="search" placeholder="البحث في المشاريع..." id="projectSearch">
                            <i class="fas fa-search"></i>
                        </div>
                        <select id="statusFilter" onchange="filterProjects()">
                            <option value="">جميع الحالات</option>
                            <option value="planning">تخطيط</option>
                            <option value="active">نشط</option>
                            <option value="on_hold">متوقف</option>
                            <option value="completed">مكتمل</option>
                            <option value="cancelled">ملغي</option>
                        </select>
                        <button class="btn btn-primary" onclick="openModal('addModal')">
                            <i class="fas fa-plus"></i>
                            إضافة مشروع جديد
                        </button>
                    </div>
                </div>

                <div class="projects-grid" id="projectsGrid">
                    <?php if (empty($projects)): ?>
                        <div class="no-projects">
                            <i class="fas fa-project-diagram"></i>
                            <h3>لا توجد مشاريع</h3>
                            <p>ابدأ بإضافة مشروع جديد</p>
                            <button class="btn btn-primary" onclick="openModal('addModal')">
                                <i class="fas fa-plus"></i>
                                إضافة مشروع جديد
                            </button>
                        </div>
                    <?php else: ?>
                        <?php foreach ($projects as $project): ?>
                            <div class="project-card" data-status="<?php echo $project['status']; ?>">
                                <div class="project-header">
                                    <h3><?php echo htmlspecialchars($project['name']); ?></h3>
                                    <span class="status status-<?php echo $project['status']; ?>">
                                        <?php 
                                        $statusNames = [
                                            'planning' => 'تخطيط',
                                            'active' => 'نشط',
                                            'on_hold' => 'متوقف',
                                            'completed' => 'مكتمل',
                                            'cancelled' => 'ملغي'
                                        ];
                                        echo $statusNames[$project['status']] ?? $project['status']; 
                                        ?>
                                    </span>
                                </div>
                                
                                <div class="project-description">
                                    <p><?php echo htmlspecialchars(substr($project['description'] ?? '', 0, 100)); ?>
                                    <?php if (strlen($project['description'] ?? '') > 100): ?>...<?php endif; ?></p>
                                </div>
                                
                                <div class="project-details">
                                    <p><i class="fas fa-user"></i> <strong>العميل:</strong> <?php echo htmlspecialchars($project['client_name'] ?? 'غير محدد'); ?></p>
                                    <p><i class="fas fa-user-tie"></i> <strong>المدير:</strong> <?php echo htmlspecialchars($project['manager_name'] ?? 'غير محدد'); ?></p>
                                    <p><i class="fas fa-money-bill"></i> <strong>الميزانية:</strong> <?php echo number_format($project['budget'] ?? 0); ?> ريال</p>
                                    <p><i class="fas fa-calendar"></i> <strong>البداية:</strong> <?php echo $project['start_date'] ? date('Y/m/d', strtotime($project['start_date'])) : 'غير محدد'; ?></p>
                                    <p><i class="fas fa-calendar-check"></i> <strong>النهاية:</strong> <?php echo $project['end_date'] ? date('Y/m/d', strtotime($project['end_date'])) : 'غير محدد'; ?></p>
                                </div>
                                
                                <div class="progress-section">
                                    <div class="progress-header">
                                        <span>التقدم</span>
                                        <span><?php echo $project['progress'] ?? 0; ?>%</span>
                                    </div>
                                    <div class="progress-bar">
                                        <div class="progress-fill" style="width: <?php echo $project['progress'] ?? 0; ?>%"></div>
                                    </div>
                                </div>
                                
                                <div class="project-actions">
                                    <button class="btn btn-secondary btn-sm" title="عرض" onclick="viewProject(<?php echo $project['id']; ?>)">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                    <button class="btn btn-primary btn-sm" title="تعديل" onclick="editProject(<?php echo htmlspecialchars(json_encode($project)); ?>)">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button class="btn btn-danger btn-sm" title="حذف" onclick="deleteProject(<?php echo $project['id']; ?>, '<?php echo htmlspecialchars($project['name']); ?>')">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>

    <!-- Add Project Modal -->
    <div id="addModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('addModal')">&times;</span>
            <h2>إضافة مشروع جديد</h2>
            <form method="POST" id="addForm">
                <input type="hidden" name="action" value="create">
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="add_name">اسم المشروع</label>
                        <input type="text" id="add_name" name="name" required>
                    </div>
                    <div class="form-group">
                        <label for="add_client_name">اسم العميل</label>
                        <input type="text" id="add_client_name" name="client_name" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="add_description">وصف المشروع</label>
                    <textarea id="add_description" name="description" rows="3"></textarea>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="add_client_email">بريد العميل</label>
                        <input type="email" id="add_client_email" name="client_email">
                    </div>
                    <div class="form-group">
                        <label for="add_client_phone">هاتف العميل</label>
                        <input type="text" id="add_client_phone" name="client_phone">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="add_start_date">تاريخ البداية</label>
                        <input type="date" id="add_start_date" name="start_date" required>
                    </div>
                    <div class="form-group">
                        <label for="add_end_date">تاريخ النهاية</label>
                        <input type="date" id="add_end_date" name="end_date" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="add_budget">الميزانية (ريال)</label>
                        <input type="number" id="add_budget" name="budget" step="0.01" min="0">
                    </div>
                    <div class="form-group">
                        <label for="add_manager_id">مدير المشروع</label>
                        <select id="add_manager_id" name="manager_id" required>
                            <option value="">اختر المدير</option>
                            <?php foreach ($managers as $manager): ?>
                                <option value="<?php echo $manager['id']; ?>"><?php echo htmlspecialchars($manager['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="add_status">حالة المشروع</label>
                        <select id="add_status" name="status" required>
                            <option value="planning">تخطيط</option>
                            <option value="active">نشط</option>
                            <option value="on_hold">متوقف</option>
                            <option value="completed">مكتمل</option>
                            <option value="cancelled">ملغي</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="add_priority">الأولوية</label>
                        <select id="add_priority" name="priority" required>
                            <option value="low">منخفضة</option>
                            <option value="medium" selected>متوسطة</option>
                            <option value="high">عالية</option>
                            <option value="urgent">عاجلة</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('addModal')">إلغاء</button>
                    <button type="submit" class="btn btn-primary">إضافة المشروع</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Project Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('editModal')">&times;</span>
            <h2>تعديل المشروع</h2>
            <form method="POST" id="editForm">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" id="edit_id">
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_name">اسم المشروع</label>
                        <input type="text" id="edit_name" name="name" required>
                    </div>
                    <div class="form-group">
                        <label for="edit_client_name">اسم العميل</label>
                        <input type="text" id="edit_client_name" name="client_name" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="edit_description">وصف المشروع</label>
                    <textarea id="edit_description" name="description" rows="3"></textarea>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_client_email">بريد العميل</label>
                        <input type="email" id="edit_client_email" name="client_email">
                    </div>
                    <div class="form-group">
                        <label for="edit_client_phone">هاتف العميل</label>
                        <input type="text" id="edit_client_phone" name="client_phone">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_start_date">تاريخ البداية</label>
                        <input type="date" id="edit_start_date" name="start_date" required>
                    </div>
                    <div class="form-group">
                        <label for="edit_end_date">تاريخ النهاية</label>
                        <input type="date" id="edit_end_date" name="end_date" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_budget">الميزانية (ريال)</label>
                        <input type="number" id="edit_budget" name="budget" step="0.01" min="0">
                    </div>
                    <div class="form-group">
                        <label for="edit_manager_id">مدير المشروع</label>
                        <select id="edit_manager_id" name="manager_id" required>
                            <option value="">اختر المدير</option>
                            <?php foreach ($managers as $manager): ?>
                                <option value="<?php echo $manager['id']; ?>"><?php echo htmlspecialchars($manager['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_status">حالة المشروع</label>
                        <select id="edit_status" name="status" required>
                            <option value="planning">تخطيط</option>
                            <option value="active">نشط</option>
                            <option value="on_hold">متوقف</option>
                            <option value="completed">مكتمل</option>
                            <option value="cancelled">ملغي</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="edit_priority">الأولوية</label>
                        <select id="edit_priority" name="priority" required>
                            <option value="low">منخفضة</option>
                            <option value="medium">متوسطة</option>
                            <option value="high">عالية</option>
                            <option value="urgent">عاجلة</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="edit_progress">نسبة التقدم (%)</label>
                    <input type="range" id="edit_progress" name="progress" min="0" max="100" value="0" oninput="updateProgressValue(this.value)">
                    <span id="progressValue">0%</span>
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
        // Project management functions
        function editProject(project) {
            document.getElementById('edit_id').value = project.id;
            document.getElementById('edit_name').value = project.name;
            document.getElementById('edit_description').value = project.description || '';
            document.getElementById('edit_client_name').value = project.client_name || '';
            document.getElementById('edit_client_email').value = project.client_email || '';
            document.getElementById('edit_client_phone').value = project.client_phone || '';
            document.getElementById('edit_start_date').value = project.start_date || '';
            document.getElementById('edit_end_date').value = project.end_date || '';
            document.getElementById('edit_budget').value = project.budget || '';
            document.getElementById('edit_manager_id').value = project.manager_id || '';
            document.getElementById('edit_status').value = project.status;
            document.getElementById('edit_priority').value = project.priority;
            document.getElementById('edit_progress').value = project.progress || 0;
            updateProgressValue(project.progress || 0);
            openModal('editModal');
        }
        
        function deleteProject(id, name) {
            if (confirm(`هل تريد حذف المشروع "${name}"؟\nسيتم حذف جميع المهام المرتبطة بهذا المشروع.\nهذا الإجراء لا يمكن التراجع عنه.`)) {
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
        
        function viewProject(id) {
            // إعادة توجيه لصفحة تفاصيل المشروع
            window.location.href = `project-details.php?id=${id}`;
        }
        
        function updateProgressValue(value) {
            document.getElementById('progressValue').textContent = value + '%';
        }
        
        // Search functionality
        document.getElementById('projectSearch').addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const projectCards = document.querySelectorAll('.project-card');
            
            projectCards.forEach(card => {
                const text = card.textContent.toLowerCase();
                card.style.display = text.includes(searchTerm) ? 'block' : 'none';
            });
            
            updateNoResultsMessage();
        });
        
        // Filter by status
        function filterProjects() {
            const statusFilter = document.getElementById('statusFilter').value;
            const projectCards = document.querySelectorAll('.project-card');
            
            projectCards.forEach(card => {
                const cardStatus = card.getAttribute('data-status');
                if (!statusFilter || cardStatus === statusFilter) {
                    card.style.display = 'block';
                } else {
                    card.style.display = 'none';
                }
            });
            
            updateNoResultsMessage();
        }
        
        function updateNoResultsMessage() {
            const projectCards = document.querySelectorAll('.project-card');
            const visibleCards = Array.from(projectCards).filter(card => card.style.display !== 'none');
            const grid = document.getElementById('projectsGrid');
            
            // Remove existing no results message
            const existingMessage = grid.querySelector('.no-results-search');
            if (existingMessage) {
                existingMessage.remove();
            }
            
            if (visibleCards.length === 0 && projectCards.length > 0) {
                const noResultsDiv = document.createElement('div');
                noResultsDiv.className = 'no-results-search';
                noResultsDiv.innerHTML = `
                    <div style="text-align: center; padding: 40px; color: #666;">
                        <i class="fas fa-search" style="font-size: 3rem; margin-bottom: 15px; opacity: 0.3;"></i>
                        <h3>لا توجد نتائج</h3>
                        <p>لا توجد مشاريع تطابق معايير البحث أو الفلترة</p>
                        <button class="btn btn-secondary" onclick="clearFilters()">
                            <i class="fas fa-times"></i>
                            مسح الفلاتر
                        </button>
                    </div>
                `;
                grid.appendChild(noResultsDiv);
            }
        }
        
        function clearFilters() {
            document.getElementById('projectSearch').value = '';
            document.getElementById('statusFilter').value = '';
            
            const projectCards = document.querySelectorAll('.project-card');
            projectCards.forEach(card => {
                card.style.display = 'block';
            });
            
            const noResultsMessage = document.querySelector('.no-results-search');
            if (noResultsMessage) {
                noResultsMessage.remove();
            }
        }
        
        // Form validation
        document.getElementById('addForm').addEventListener('submit', function(e) {
            if (!validateProjectForm(this)) {
                e.preventDefault();
            }
        });
        
        document.getElementById('editForm').addEventListener('submit', function(e) {
            if (!validateProjectForm(this)) {
                e.preventDefault();
            }
        });
        
        function validateProjectForm(form) {
            const name = form.querySelector('[name="name"]').value.trim();
            const clientName = form.querySelector('[name="client_name"]').value.trim();
            const startDate = form.querySelector('[name="start_date"]').value;
            const endDate = form.querySelector('[name="end_date"]').value;
            const managerId = form.querySelector('[name="manager_id"]').value;
            
            if (!name) {
                alert('يرجى إدخال اسم المشروع');
                return false;
            }
            
            if (!clientName) {
                alert('يرجى إدخال اسم العميل');
                return false;
            }
            
            if (!startDate) {
                alert('يرجى إدخال تاريخ البداية');
                return false;
            }
            
            if (!endDate) {
                alert('يرجى إدخال تاريخ النهاية');
                return false;
            }
            
            if (new Date(startDate) >= new Date(endDate)) {
                alert('تاريخ النهاية يجب أن يكون بعد تاريخ البداية');
                return false;
            }
            
            if (!managerId) {
                alert('يرجى اختيار مدير المشروع');
                return false;
            }
            
            return true;
        }
        
        // Auto-set default dates
        function setDefaultDates() {
            const today = new Date();
            const nextMonth = new Date(today.setMonth(today.getMonth() + 1));
            
            const startDateInput = document.getElementById('add_start_date');
            const endDateInput = document.getElementById('add_end_date');
            
            if (!startDateInput.value) {
                startDateInput.value = new Date().toISOString().split('T')[0];
            }
            
            if (!endDateInput.value) {
                endDateInput.value = nextMonth.toISOString().split('T')[0];
            }
        }
        
        // Initialize when modal opens
        window.openModal = function(modalId) {
            const modal = document.getElementById(modalId);
            if (modal) {
                modal.style.display = 'block';
                document.body.style.overflow = 'hidden';
                
                if (modalId === 'addModal') {
                    setDefaultDates();
                }
                
                // Focus first input
                const firstInput = modal.querySelector('input, select, textarea');
                if (firstInput) {
                    setTimeout(() => firstInput.focus(), 100);
                }
            }
        };
        
        // Export projects functionality
        function exportProjects() {
            const projects = Array.from(document.querySelectorAll('.project-card')).map(card => {
                return {
                    name: card.querySelector('h3').textContent,
                    status: card.querySelector('.status').textContent,
                    client: card.querySelector('.project-details p:first-child').textContent.split(':')[1]?.trim(),
                    manager: card.querySelector('.project-details p:nth-child(2)').textContent.split(':')[1]?.trim(),
                    budget: card.querySelector('.project-details p:nth-child(3)').textContent.split(':')[1]?.trim(),
                    progress: card.querySelector('.progress-header span:last-child').textContent
                };
            });
            
            // Simple CSV export
            const csv = [
                ['اسم المشروع', 'الحالة', 'العميل', 'المدير', 'الميزانية', 'التقدم'],
                ...projects.map(p => [p.name, p.status, p.client, p.manager, p.budget, p.progress])
            ].map(row => row.join(',')).join('\n');
            
            const blob = new Blob(['\ufeff' + csv], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = 'projects_' + new Date().toISOString().split('T')[0] + '.csv';
            link.click();
        }
        
        // Add export button to header
        document.addEventListener('DOMContentLoaded', function() {
            const headerActions = document.querySelector('.header-actions');
            if (headerActions) {
                const exportBtn = document.createElement('button');
                exportBtn.className = 'btn btn-secondary';
                exportBtn.innerHTML = '<i class="fas fa-download"></i> تصدير';
                exportBtn.onclick = exportProjects;
                headerActions.insertBefore(exportBtn, headerActions.lastElementChild);
            }
        });
        
        // Auto-hide alerts
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                alert.style.opacity = '0';
                alert.style.transform = 'translateY(-20px)';
                setTimeout(() => alert.remove(), 300);
            });
        }, 5000);
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Ctrl + N for new project
            if (e.ctrlKey && e.key === 'n') {
                e.preventDefault();
                openModal('addModal');
            }
            
            // Ctrl + F for search
            if (e.ctrlKey && e.key === 'f') {
                e.preventDefault();
                document.getElementById('projectSearch').focus();
            }
        });
        
        console.log('✅ Projects page loaded successfully');
    </script>
    
    <style>
        /* Additional styles for projects page */
        .header-actions {
            display: flex;
            gap: 15px;
            align-items: center;
            flex-wrap: wrap;
        }
        
        .search-box {
            position: relative;
        }
        
        .search-box input {
            padding: 8px 35px 8px 15px;
            border: 1px solid var(--gray-300);
            border-radius: var(--border-radius);
            width: 250px;
        }
        
        .search-box i {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--gray-500);
        }
        
        .project-description {
            margin-bottom: 15px;
            color: var(--gray-600);
            font-size: 14px;
            line-height: 1.4;
        }
        
        .project-details p {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 8px;
            font-size: 14px;
        }
        
        .project-details i {
            width: 16px;
            color: var(--primary-color);
        }
        
        .no-projects {
            grid-column: 1 / -1;
            text-align: center;
            padding: 60px 20px;
            color: var(--gray-500);
        }
        
        .no-projects i {
            font-size: 4rem;
            margin-bottom: 20px;
            color: var(--gray-300);
        }
        
        .no-projects h3 {
            margin-bottom: 10px;
            color: var(--gray-600);
        }
        
        .status-planning {
            background: rgba(25, 118, 210, 0.1);
            color: var(--secondary-color);
            border: 1px solid rgba(25, 118, 210, 0.2);
        }
        
        .status-cancelled {
            background: rgba(158, 158, 158, 0.1);
            color: var(--gray-600);
            border: 1px solid rgba(158, 158, 158, 0.2);
        }
        
        #edit_progress {
            width: 100%;
            margin-bottom: 10px;
        }
        
        #progressValue {
            font-weight: 600;
            color: var(--primary-color);
        }
        
        @media (max-width: 768px) {
            .header-actions {
                flex-direction: column;
                align-items: stretch;
            }
            
            .search-box input {
                width: 100%;
            }
            
            .projects-grid {
                grid-template-columns: 1fr;
            }
        }
        
        /* Animation for project cards */
        .project-card {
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
        
        /* Progress bar enhancements */
        .progress-fill {
            position: relative;
            transition: width 0.5s ease;
        }
        
        .progress-fill::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
            animation: shimmer 2s infinite;
        }
        
        /* Priority indicators */
        .priority-indicator {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            display: inline-block;
            margin-left: 5px;
        }
        
        .priority-low .priority-indicator {
            background: var(--success-color);
        }
        
        .priority-medium .priority-indicator {
            background: var(--warning-color);
        }
        
        .priority-high .priority-indicator {
            background: var(--danger-color);
        }
        
        .priority-urgent .priority-indicator {
            background: var(--danger-color);
            animation: pulse 1s infinite;
        }

/* إصلاح خاص بنافذة إضافة المشروع */
#addModal .form-group {
    margin-bottom: 25px; /* زيادة المسافة */
}

#addModal select {
    position: relative !important;
    z-index: 1000 !important;
}

#addModal .modal-content {
    max-height: 95vh !important;
    min-height: 700px !important;
    margin: 1% auto !important;
    overflow-y: auto !important;
}

/* إجبار select على عرض الخيارات لأسفل */
#add_manager_id {
    position: relative;
}

#add_manager_id option {
    background: white;
    color: black;
    padding: 8px;
}

/* تحسين للموبايل */
@media (max-width: 768px) {
    #addModal .modal-content {
        margin: 5% auto !important;
        max-height: 90vh !important;
        width: 95% !important;
    }
}

    </style>
</body>
</html>