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

// معالجة الإجراءات
if ($_POST && isset($_POST['action'])) {
    switch ($_POST['action']) {
        case 'create':
            try {
                $stmt = $db->prepare("
                    INSERT INTO tasks (title, description, project_id, assigned_to, assigned_by, 
                                     due_date, status, priority, estimated_hours) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                
                $result = $stmt->execute([
                    $_POST['title'],
                    $_POST['description'],
                    $_POST['project_id'] ?: null,
                    $_POST['assigned_to'],
                    $_SESSION['user_id'],
                    $_POST['due_date'],
                    $_POST['status'],
                    $_POST['priority'],
                    $_POST['estimated_hours'] ?: null
                ]);
                
                if ($result) {
                    $message = 'تم إنشاء المهمة بنجاح';
                    $messageType = 'success';
                    
                    // إشعار للمستخدم المكلف
                    $stmt = $db->prepare("
                        INSERT INTO notifications (user_id, title, message, type, related_type, related_id) 
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $_POST['assigned_to'],
                        'مهمة جديدة',
                        'تم تكليفك بمهمة جديدة: ' . $_POST['title'],
                        'info',
                        'task',
                        $db->lastInsertId()
                    ]);
                    
                    // تسجيل النشاط
                    $userObj = new User($db);
                    $userObj->logActivity($_SESSION['user_id'], 'task_created', 'تم إنشاء مهمة جديدة: ' . $_POST['title']);
                }
            } catch (Exception $e) {
                $message = 'خطأ: ' . $e->getMessage();
                $messageType = 'error';
            }
            break;
            
        case 'update':
            try {
                $stmt = $db->prepare("
                    UPDATE tasks 
                    SET title = ?, description = ?, project_id = ?, assigned_to = ?, 
                        due_date = ?, status = ?, priority = ?, progress = ?, 
                        estimated_hours = ?, actual_hours = ?
                    WHERE id = ?
                ");
                
                $result = $stmt->execute([
                    $_POST['title'],
                    $_POST['description'],
                    $_POST['project_id'] ?: null,
                    $_POST['assigned_to'],
                    $_POST['due_date'],
                    $_POST['status'],
                    $_POST['priority'],
                    $_POST['progress'],
                    $_POST['estimated_hours'] ?: null,
                    $_POST['actual_hours'] ?: null,
                    $_POST['id']
                ]);
                
                if ($result) {
                    $message = 'تم تحديث المهمة بنجاح';
                    $messageType = 'success';
                    
                    // تسجيل النشاط
                    $userObj = new User($db);
                    $userObj->logActivity($_SESSION['user_id'], 'task_updated', 'تم تحديث المهمة: ' . $_POST['title']);
                }
            } catch (Exception $e) {
                $message = 'خطأ: ' . $e->getMessage();
                $messageType = 'error';
            }
            break;
            
        case 'delete':
            try {
                $stmt = $db->prepare("SELECT title FROM tasks WHERE id = ?");
                $stmt->execute([$_POST['id']]);
                $taskTitle = $stmt->fetchColumn();
                
                $stmt = $db->prepare("DELETE FROM tasks WHERE id = ?");
                $result = $stmt->execute([$_POST['id']]);
                
                if ($result) {
                    $message = 'تم حذف المهمة بنجاح';
                    $messageType = 'success';
                    
                    // تسجيل النشاط
                    $userObj = new User($db);
                    $userObj->logActivity($_SESSION['user_id'], 'task_deleted', 'تم حذف المهمة: ' . $taskTitle);
                }
            } catch (Exception $e) {
                $message = 'خطأ: ' . $e->getMessage();
                $messageType = 'error';
            }
            break;
            
        case 'update_status':
            try {
                $newStatus = $_POST['new_status'];
                $progress = ($newStatus == 'completed') ? 100 : (($newStatus == 'in_progress') ? 50 : 0);
                
                $stmt = $db->prepare("UPDATE tasks SET status = ?, progress = ? WHERE id = ?");
                $result = $stmt->execute([$newStatus, $progress, $_POST['task_id']]);
                
                if ($result) {
                    // إرسال استجابة JSON
                    echo json_encode(['success' => true, 'message' => 'تم تحديث حالة المهمة']);
                    exit();
                }
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
                exit();
            }
            break;
    }
}

// جلب المهام مع فلترة حسب الدور
$userRole = $_SESSION['user_role'];
$userId = $_SESSION['user_id'];

try {
    if ($userRole == 'employee') {
        // الموظف يرى المهام المكلف بها فقط
        $stmt = $db->prepare("
            SELECT t.*, p.name as project_name, 
                   u1.name as assigned_to_name, u2.name as assigned_by_name
            FROM tasks t 
            LEFT JOIN projects p ON t.project_id = p.id 
            LEFT JOIN users u1 ON t.assigned_to = u1.id 
            LEFT JOIN users u2 ON t.assigned_by = u2.id 
            WHERE t.assigned_to = ?
            ORDER BY t.created_at DESC
        ");
        $stmt->execute([$userId]);
    } else {
        // المديرين يرون جميع المهام
        $stmt = $db->prepare("
            SELECT t.*, p.name as project_name, 
                   u1.name as assigned_to_name, u2.name as assigned_by_name
            FROM tasks t 
            LEFT JOIN projects p ON t.project_id = p.id 
            LEFT JOIN users u1 ON t.assigned_to = u1.id 
            LEFT JOIN users u2 ON t.assigned_by = u2.id 
            ORDER BY t.created_at DESC
        ");
        $stmt->execute();
    }
    $tasks = $stmt->fetchAll();
    
    // جلب المشاريع للقوائم المنسدلة
    $stmt = $db->query("SELECT id, name FROM projects WHERE status IN ('active', 'planning') ORDER BY name");
    $projects = $stmt->fetchAll();
    
    // جلب الموظفين
    $stmt = $db->query("SELECT id, name FROM users WHERE status = 'active' ORDER BY name");
    $employees = $stmt->fetchAll();
    
} catch (Exception $e) {
    $tasks = [];
    $projects = [];
    $employees = [];
    $message = 'خطأ في جلب البيانات: ' . $e->getMessage();
    $messageType = 'error';
}

// تصنيف المهام حسب الحالة
$tasksByStatus = [
    'pending' => [],
    'in_progress' => [],
    'completed' => []
];

foreach ($tasks as $task) {
    $status = $task['status'];
    if (array_key_exists($status, $tasksByStatus)) {
        $tasksByStatus[$status][] = $task;
    } else {
        $tasksByStatus['pending'][] = $task;
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>المهام - Xfera Media</title>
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
                    <h1>إدارة المهام</h1>
                    <div class="header-actions">
                        <div class="task-filters">
                            <select id="priorityFilter" onchange="filterTasks()">
                                <option value="">جميع الأولويات</option>
                                <option value="low">منخفضة</option>
                                <option value="medium">متوسطة</option>
                                <option value="high">عالية</option>
                                <option value="urgent">عاجلة</option>
                            </select>
                            <select id="projectFilter" onchange="filterTasks()">
                                <option value="">جميع المشاريع</option>
                                <?php foreach ($projects as $project): ?>
                                    <option value="<?php echo $project['id']; ?>"><?php echo htmlspecialchars($project['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php if ($userRole != 'employee'): ?>
                        <button class="btn btn-primary" onclick="openModal('addModal')">
                            <i class="fas fa-plus"></i>
                            إضافة مهمة جديدة
                        </button>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="tasks-board">
                    <!-- مهام معلقة -->
                    <div class="tasks-column" data-status="pending">
                        <div class="column-header">
                            <h3><i class="fas fa-clock"></i> مهام معلقة</h3>
                            <span class="task-count"><?php echo count($tasksByStatus['pending']); ?></span>
                        </div>
                        <div class="tasks-list" id="pending-tasks">
                            <?php foreach ($tasksByStatus['pending'] as $task): ?>
                                <?php 
                                $isOverdue = $task['due_date'] && new DateTime($task['due_date']) < new DateTime();
                                $canEdit = $_SESSION['user_role'] != 'employee' || $task['assigned_to'] == $_SESSION['user_id'];
                                ?>
                                <div class="task-card <?php echo $isOverdue ? 'overdue' : ''; ?>" 
                                     data-task-id="<?php echo $task['id']; ?>"
                                     data-priority="<?php echo $task['priority']; ?>"
                                     data-project="<?php echo $task['project_id'] ?? ''; ?>">
                                     
                                    <div class="task-header">
                                        <div class="task-title"><?php echo htmlspecialchars($task['title']); ?></div>
                                        <span class="task-priority priority-<?php echo $task['priority']; ?>">
                                            <?php 
                                            $priorities = [
                                                'low' => 'منخفضة',
                                                'medium' => 'متوسطة', 
                                                'high' => 'عالية',
                                                'urgent' => 'عاجلة'
                                            ];
                                            echo $priorities[$task['priority']] ?? $task['priority']; 
                                            ?>
                                        </span>
                                    </div>
                                    
                                    <?php if ($task['description']): ?>
                                    <div class="task-description">
                                        <?php echo htmlspecialchars(substr($task['description'], 0, 100)); ?>
                                        <?php if (strlen($task['description']) > 100): ?>...<?php endif; ?>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <div class="task-meta">
                                        <i class="fas fa-user"></i>
                                        <span><?php echo htmlspecialchars($task['assigned_to_name']); ?></span>
                                    </div>
                                    
                                    <?php if ($task['project_name']): ?>
                                    <div class="task-meta">
                                        <i class="fas fa-project-diagram"></i>
                                        <span><?php echo htmlspecialchars($task['project_name']); ?></span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if ($task['due_date']): ?>
                                    <div class="task-meta">
                                        <i class="fas fa-calendar"></i>
                                        <span>
                                            <?php 
                                            $dueDate = new DateTime($task['due_date']);
                                            echo $dueDate->format('Y/m/d H:i');
                                            
                                            if ($isOverdue) {
                                                echo ' <span style="color: var(--danger-color); font-weight: bold;">(متأخر)</span>';
                                            }
                                            ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <div class="task-actions">
                                        <button class="btn btn-primary btn-sm" onclick="updateTaskStatus(<?php echo $task['id']; ?>, 'in_progress')">
                                            <i class="fas fa-play"></i> بدء
                                        </button>
                                        
                                        <?php if ($canEdit): ?>
                                            <button class="btn btn-secondary btn-sm" onclick="editTask(<?php echo htmlspecialchars(json_encode($task)); ?>)">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                        <?php endif; ?>
                                        
                                        <?php if ($_SESSION['user_role'] != 'employee'): ?>
                                            <button class="btn btn-danger btn-sm" onclick="deleteTask(<?php echo $task['id']; ?>, '<?php echo htmlspecialchars($task['title']); ?>')">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            
                            <?php if (empty($tasksByStatus['pending'])): ?>
                                <div class="empty-column">
                                    <i class="fas fa-inbox"></i>
                                    <p>لا توجد مهام معلقة</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- مهام قيد التنفيذ -->
                    <div class="tasks-column" data-status="in_progress">
                        <div class="column-header">
                            <h3><i class="fas fa-spinner"></i> قيد التنفيذ</h3>
                            <span class="task-count"><?php echo count($tasksByStatus['in_progress']); ?></span>
                        </div>
                        <div class="tasks-list" id="in_progress-tasks">
                            <?php foreach ($tasksByStatus['in_progress'] as $task): ?>
                                <?php 
                                $isOverdue = $task['due_date'] && new DateTime($task['due_date']) < new DateTime();
                                $canEdit = $_SESSION['user_role'] != 'employee' || $task['assigned_to'] == $_SESSION['user_id'];
                                ?>
                                <div class="task-card <?php echo $isOverdue ? 'overdue' : ''; ?>" 
                                     data-task-id="<?php echo $task['id']; ?>"
                                     data-priority="<?php echo $task['priority']; ?>"
                                     data-project="<?php echo $task['project_id'] ?? ''; ?>">
                                     
                                    <div class="task-header">
                                        <div class="task-title"><?php echo htmlspecialchars($task['title']); ?></div>
                                        <span class="task-priority priority-<?php echo $task['priority']; ?>">
                                            <?php 
                                            $priorities = [
                                                'low' => 'منخفضة',
                                                'medium' => 'متوسطة',
                                                'high' => 'عالية',
                                                'urgent' => 'عاجلة'
                                            ];
                                            echo $priorities[$task['priority']] ?? $task['priority']; 
                                            ?>
                                        </span>
                                    </div>
                                    
                                    <?php if ($task['description']): ?>
                                    <div class="task-description">
                                        <?php echo htmlspecialchars(substr($task['description'], 0, 100)); ?>
                                        <?php if (strlen($task['description']) > 100): ?>...<?php endif; ?>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <div class="task-meta">
                                        <i class="fas fa-user"></i>
                                        <span><?php echo htmlspecialchars($task['assigned_to_name']); ?></span>
                                    </div>
                                    
                                    <?php if ($task['project_name']): ?>
                                    <div class="task-meta">
                                        <i class="fas fa-project-diagram"></i>
                                        <span><?php echo htmlspecialchars($task['project_name']); ?></span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if ($task['due_date']): ?>
                                    <div class="task-meta">
                                        <i class="fas fa-calendar"></i>
                                        <span>
                                            <?php 
                                            $dueDate = new DateTime($task['due_date']);
                                            echo $dueDate->format('Y/m/d H:i');
                                            
                                            if ($isOverdue) {
                                                echo ' <span style="color: var(--danger-color); font-weight: bold;">(متأخر)</span>';
                                            }
                                            ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if ($task['progress'] > 0): ?>
                                    <div class="task-progress">
                                        <div class="progress-header">
                                            <span>التقدم</span>
                                            <span><?php echo $task['progress'] ?? 0; ?>%</span>
                                        </div>
                                        <div class="progress-bar">
                                            <div class="progress-fill" style="width: <?php echo $task['progress'] ?? 0; ?>%"></div>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <div class="task-actions">
                                        <button class="btn btn-success btn-sm" onclick="updateTaskStatus(<?php echo $task['id']; ?>, 'completed')">
                                            <i class="fas fa-check"></i> إنهاء
                                        </button>
                                        
                                        <?php if ($canEdit): ?>
                                            <button class="btn btn-secondary btn-sm" onclick="editTask(<?php echo htmlspecialchars(json_encode($task)); ?>)">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                        <?php endif; ?>
                                        
                                        <?php if ($_SESSION['user_role'] != 'employee'): ?>
                                            <button class="btn btn-danger btn-sm" onclick="deleteTask(<?php echo $task['id']; ?>, '<?php echo htmlspecialchars($task['title']); ?>')">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            
                            <?php if (empty($tasksByStatus['in_progress'])): ?>
                                <div class="empty-column">
                                    <i class="fas fa-cogs"></i>
                                    <p>لا توجد مهام قيد التنفيذ</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- مهام مكتملة -->
                    <div class="tasks-column" data-status="completed">
                        <div class="column-header">
                            <h3><i class="fas fa-check-circle"></i> مكتملة</h3>
                            <span class="task-count"><?php echo count($tasksByStatus['completed']); ?></span>
                        </div>
                        <div class="tasks-list" id="completed-tasks">
                            <?php foreach ($tasksByStatus['completed'] as $task): ?>
                                <div class="task-card completed" 
                                     data-task-id="<?php echo $task['id']; ?>"
                                     data-priority="<?php echo $task['priority']; ?>"
                                     data-project="<?php echo $task['project_id'] ?? ''; ?>">
                                     
                                    <div class="task-header">
                                        <div class="task-title"><?php echo htmlspecialchars($task['title']); ?></div>
                                        <i class="fas fa-check-circle" style="color: var(--success-color);"></i>
                                    </div>
                                    
                                    <?php if ($task['description']): ?>
                                    <div class="task-description">
                                        <?php echo htmlspecialchars(substr($task['description'], 0, 100)); ?>
                                        <?php if (strlen($task['description']) > 100): ?>...<?php endif; ?>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <div class="task-meta">
                                        <i class="fas fa-user"></i>
                                        <span><?php echo htmlspecialchars($task['assigned_to_name']); ?></span>
                                    </div>
                                    
                                    <?php if ($task['project_name']): ?>
                                    <div class="task-meta">
                                        <i class="fas fa-project-diagram"></i>
                                        <span><?php echo htmlspecialchars($task['project_name']); ?></span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if ($task['due_date']): ?>
                                    <div class="task-meta">
                                        <i class="fas fa-calendar"></i>
                                        <span>
                                            <?php 
                                            $dueDate = new DateTime($task['due_date']);
                                            echo $dueDate->format('Y/m/d H:i');
                                            ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                            
                            <?php if (empty($tasksByStatus['completed'])): ?>
                                <div class="empty-column">
                                    <i class="fas fa-trophy"></i>
                                    <p>لا توجد مهام مكتملة</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Add Task Modal -->
    <?php if ($userRole != 'employee'): ?>
    <div id="addModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('addModal')">&times;</span>
            <h2>إضافة مهمة جديدة</h2>
            <form method="POST" id="addTaskForm">
                <input type="hidden" name="action" value="create">
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="add_title">عنوان المهمة</label>
                        <input type="text" id="add_title" name="title" required>
                    </div>
                    <div class="form-group">
                        <label for="add_assigned_to">مكلف إلى</label>
                        <select id="add_assigned_to" name="assigned_to" required>
                            <option value="">اختر الموظف</option>
                            <?php foreach ($employees as $employee): ?>
                                <option value="<?php echo $employee['id']; ?>"><?php echo htmlspecialchars($employee['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="add_description">وصف المهمة</label>
                    <textarea id="add_description" name="description" rows="3"></textarea>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="add_project_id">المشروع</label>
                        <select id="add_project_id" name="project_id">
                            <option value="">اختر المشروع (اختياري)</option>
                            <?php foreach ($projects as $project): ?>
                                <option value="<?php echo $project['id']; ?>"><?php echo htmlspecialchars($project['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="add_due_date">تاريخ الاستحقاق</label>
                        <input type="datetime-local" id="add_due_date" name="due_date" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="add_priority">الأولوية</label>
                        <select id="add_priority" name="priority" required>
                            <option value="low">منخفضة</option>
                            <option value="medium" selected>متوسطة</option>
                            <option value="high">عالية</option>
                            <option value="urgent">عاجلة</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="add_estimated_hours">الساعات المقدرة</label>
                        <input type="number" id="add_estimated_hours" name="estimated_hours" min="1" step="0.5">
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="add_status">الحالة</label>
                    <select id="add_status" name="status" required>
                        <option value="pending">معلقة</option>
                        <option value="in_progress">قيد التنفيذ</option>
                        <option value="completed">مكتملة</option>
                    </select>
                </div>
                
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('addModal')">إلغاء</button>
                    <button type="submit" class="btn btn-primary">إضافة المهمة</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <!-- Edit Task Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('editModal')">&times;</span>
            <h2>تعديل المهمة</h2>
            <form method="POST" id="editTaskForm">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" id="edit_id">
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_title">عنوان المهمة</label>
                        <input type="text" id="edit_title" name="title" required>
                    </div>
                    <div class="form-group">
                        <label for="edit_assigned_to">مكلف إلى</label>
                        <select id="edit_assigned_to" name="assigned_to" required <?php echo $userRole == 'employee' ? 'disabled' : ''; ?>>
                            <?php foreach ($employees as $employee): ?>
                                <option value="<?php echo $employee['id']; ?>"><?php echo htmlspecialchars($employee['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="edit_description">وصف المهمة</label>
                    <textarea id="edit_description" name="description" rows="3"></textarea>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_project_id">المشروع</label>
                        <select id="edit_project_id" name="project_id" <?php echo $userRole == 'employee' ? 'disabled' : ''; ?>>
                            <option value="">اختر المشروع (اختياري)</option>
                            <?php foreach ($projects as $project): ?>
                                <option value="<?php echo $project['id']; ?>"><?php echo htmlspecialchars($project['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="edit_due_date">تاريخ الاستحقاق</label>
                        <input type="datetime-local" id="edit_due_date" name="due_date" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_priority">الأولوية</label>
                        <select id="edit_priority" name="priority" required>
                            <option value="low">منخفضة</option>
                            <option value="medium">متوسطة</option>
                            <option value="high">عالية</option>
                            <option value="urgent">عاجلة</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="edit_estimated_hours">الساعات المقدرة</label>
                        <input type="number" id="edit_estimated_hours" name="estimated_hours" min="1" step="0.5">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_status">الحالة</label>
                        <select id="edit_status" name="status" required>
                            <option value="pending">معلقة</option>
                            <option value="in_progress">قيد التنفيذ</option>
                            <option value="completed">مكتملة</option>
                            <option value="cancelled">ملغية</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="edit_actual_hours">الساعات الفعلية</label>
                        <input type="number" id="edit_actual_hours" name="actual_hours" min="0" step="0.5">
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="edit_progress">نسبة الإنجاز (%)</label>
                    <input type="range" id="edit_progress" name="progress" min="0" max="100" value="0" oninput="updateProgressDisplay(this.value)">
                    <span id="progressDisplay">0%</span>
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
        // Task management functions
        function editTask(task) {
            document.getElementById('edit_id').value = task.id;
            document.getElementById('edit_title').value = task.title;
            document.getElementById('edit_description').value = task.description || '';
            document.getElementById('edit_assigned_to').value = task.assigned_to;
            document.getElementById('edit_project_id').value = task.project_id || '';
            document.getElementById('edit_due_date').value = task.due_date ? task.due_date.replace(' ', 'T') : '';
            document.getElementById('edit_priority').value = task.priority;
            document.getElementById('edit_status').value = task.status;
            document.getElementById('edit_estimated_hours').value = task.estimated_hours || '';
            document.getElementById('edit_actual_hours').value = task.actual_hours || '';
            document.getElementById('edit_progress').value = task.progress || 0;
            updateProgressDisplay(task.progress || 0);
            openModal('editModal');
        }
        
        function deleteTask(id, title) {
            if (confirm(`هل تريد حذف المهمة "${title}"؟\nهذا الإجراء لا يمكن التراجع عنه.`)) {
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
        
        function updateTaskStatus(taskId, newStatus) {
            fetch(window.location.href, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=update_status&task_id=${taskId}&new_status=${newStatus}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    alert('خطأ في تحديث الحالة: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('خطأ في الاتصال بالخادم');
            });
        }
        
        function updateProgressDisplay(value) {
            document.getElementById('progressDisplay').textContent = value + '%';
        }
        
        // Filter functions
        function filterTasks() {
            const priorityFilter = document.getElementById('priorityFilter').value;
            const projectFilter = document.getElementById('projectFilter').value;
            const taskCards = document.querySelectorAll('.task-card');
            
            taskCards.forEach(card => {
                const priority = card.getAttribute('data-priority');
                const projectId = card.getAttribute('data-project');
                
                let showCard = true;
                
                if (priorityFilter && priority !== priorityFilter) {
                    showCard = false;
                }
                
                if (projectFilter && projectId !== projectFilter) {
                    showCard = false;
                }
                
                card.style.display = showCard ? 'block' : 'none';
            });
            
            updateColumnCounts();
        }
        
        function updateColumnCounts() {
            const columns = document.querySelectorAll('.tasks-column');
            columns.forEach(column => {
                const visibleTasks = column.querySelectorAll('.task-card:not([style*="display: none"])');
                const countElement = column.querySelector('.task-count');
                if (countElement) {
                    countElement.textContent = visibleTasks.length;
                }
            });
        }
        
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            // Set default due date to tomorrow
            const tomorrow = new Date();
            tomorrow.setDate(tomorrow.getDate() + 1);
            const tomorrowString = tomorrow.toISOString().slice(0, 16);
            
            const dueDateInput = document.getElementById('add_due_date');
            if (dueDateInput) {
                dueDateInput.value = tomorrowString;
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
    </script>
    
    <style>
        .tasks-board {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            min-height: 500px;
        }
        
        .tasks-column {
            background: var(--gray-100);
            border-radius: var(--border-radius);
            padding: 0;
            overflow: hidden;
        }
        
        .column-header {
            background: var(--white);
            padding: 20px;
            border-bottom: 2px solid var(--primary-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .column-header h3 {
            margin: 0;
            color: var(--gray-800);
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .task-count {
            background: var(--primary-color);
            color: var(--white);
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
        }
        
        .tasks-list {
            padding: 20px;
            min-height: 400px;
        }
        
        .task-card {
            background: var(--white);
            border-radius: var(--border-radius);
            padding: 20px;
            margin-bottom: 15px;
            box-shadow: var(--shadow);
            transition: var(--transition);
            cursor: move;
            border-right: 4px solid var(--primary-color);
        }
        
        .task-card:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }
        
        .task-card.completed {
            background: rgba(76, 175, 80, 0.05);
            border-right-color: var(--success-color);
        }
        
        .task-card.overdue {
            border-right-color: var(--danger-color);
            background: rgba(229, 57, 53, 0.05);
        }
        
        .task-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 10px;
        }
        
        .task-title {
            font-weight: 600;
            color: var(--gray-800);
            margin-bottom: 5px;
            font-size: 14px;
        }
        
        .task-priority {
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }
        
        .priority-low {
            background: rgba(76, 175, 80, 0.1);
            color: var(--success-color);
        }
        
        .priority-medium {
            background: rgba(251, 140, 0, 0.1);
            color: var(--warning-color);
        }
        
        .priority-high {
            background: rgba(229, 57, 53, 0.1);
            color: var(--danger-color);
        }
        
        .priority-urgent {
            background: var(--danger-color);
            color: var(--white);
            animation: pulse 2s infinite;
        }
        
        .task-description {
            color: var(--gray-600);
            font-size: 13px;
            margin-bottom: 10px;
            line-height: 1.4;
        }
        
        .task-meta {
            font-size: 12px;
            color: var(--gray-500);
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .task-meta i {
            width: 12px;
            color: var(--primary-color);
        }
        
        .task-progress {
            margin: 10px 0;
        }
        
        .progress-header {
            display: flex;
            justify-content: space-between;
            font-size: 12px;
            margin-bottom: 5px;
        }
        
        .progress-bar {
            height: 6px;
            background: var(--gray-200);
            border-radius: 3px;
            overflow: hidden;
        }
        
        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, var(--primary-color), var(--primary-light));
            transition: width 0.3s ease;
        }
        
        .task-actions {
            display: flex;
            gap: 8px;
            margin-top: 15px;
        }
        
        .task-actions .btn {
            padding: 6px 12px;
            font-size: 11px;
        }
        
        .empty-column {
            text-align: center;
            padding: 40px 20px;
            color: var(--gray-400);
        }
        
        .empty-column i {
            font-size: 2rem;
            margin-bottom: 10px;
            opacity: 0.5;
        }
        
        .header-actions {
            display: flex;
            gap: 15px;
            align-items: center;
            flex-wrap: wrap;
        }
        
        .task-filters {
            display: flex;
            gap: 10px;
        }
        
        .task-filters select {
            padding: 8px 12px;
            border: 1px solid var(--gray-300);
            border-radius: var(--border-radius);
            background: var(--white);
        }
        
        #edit_progress {
            width: 100%;
            margin-bottom: 10px;
        }
        
        #progressDisplay {
            font-weight: 600;
            color: var(--primary-color);
        }
        
        @media (max-width: 1200px) {
            .tasks-board {
                grid-template-columns: 1fr;
                gap: 15px;
            }
        }
        
        @media (max-width: 768px) {
            .header-actions {
                flex-direction: column;
                align-items: stretch;
            }
            
            .task-filters {
                justify-content: center;
            }
            
            .task-card {
                padding: 15px;
            }
            
            .tasks-list {
                padding: 15px;
            }
        }

/* إصلاحات خاصة بنافذة المهام */
#addModal .modal-content,
#editModal .modal-content {
    max-height: 85vh !important;
    margin: 2% auto !important;
    overflow-y: auto !important;
}

#addModal select,
#editModal select {
    position: relative !important;
    z-index: 10001 !important;
    width: 100% !important;
    background: white !important;
}

#addModal .form-group,
#editModal .form-group {
    margin-bottom: 20px !important;
    overflow: visible !important;
}

/* إصلاح خاص للقوائم المنسدلة في نوافذ المهام */
#add_assigned_to,
#add_project_id,
#add_priority,
#add_status,
#edit_assigned_to,
#edit_project_id,
#edit_priority,
#edit_status {
    position: relative !important;
    z-index: 10002 !important;
}

    </style>
</body>
</html>