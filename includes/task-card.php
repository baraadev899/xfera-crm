<?php
// Task card component
$isOverdue = $task['due_date'] && new DateTime($task['due_date']) < new DateTime();
$canEdit = $_SESSION['user_role'] != 'employee' || $task['assigned_to'] == $_SESSION['user_id'];
?>

<div class="task-card <?php echo $task['status'] == 'completed' ? 'completed' : ''; ?> <?php echo $isOverdue && $task['status'] != 'completed' ? 'overdue' : ''; ?>" 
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
            
            if ($isOverdue && $task['status'] != 'completed') {
                echo ' <span style="color: var(--danger-color); font-weight: bold;">(متأخر)</span>';
            }
            ?>
        </span>
    </div>
    <?php endif; ?>
    
    <?php if ($task['estimated_hours']): ?>
    <div class="task-meta">
        <i class="fas fa-clock"></i>
        <span><?php echo $task['estimated_hours']; ?> ساعة مقدرة</span>
        <?php if ($task['actual_hours']): ?>
            <span style="margin-right: 10px;">/ <?php echo $task['actual_hours']; ?> ساعة فعلية</span>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    
    <?php if ($task['status'] == 'in_progress' || $task['progress'] > 0): ?>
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
        <?php if ($task['status'] == 'pending'): ?>
            <button class="btn btn-primary btn-sm" onclick="updateTaskStatus(<?php echo $task['id']; ?>, 'in_progress')">
                <i class="fas fa-play"></i> بدء
            </button>
        <?php elseif ($task['status'] == 'in_progress'): ?>
            <button class="btn btn-success btn-sm" onclick="updateTaskStatus(<?php echo $task['id']; ?>, 'completed')">
                <i class="fas fa-check"></i> إنهاء
            </button>
        <?php endif; ?>
        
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