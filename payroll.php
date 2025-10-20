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

// دالة حماية من null
function safeNumber($value, $default = 0) {
    return $value !== null && is_numeric($value) ? (float)$value : (float)$default;
}

// دالة تنسيق المبالغ بالجنيه
function formatCurrency($amount) {
    return number_format(safeNumber($amount), 2) . ' جنيه';
}

// فحص الصلاحيات - السوبر ادمن و HR فقط
$userRole = $_SESSION['user_role'];
if (!in_array($userRole, ['super_admin', 'hr'])) {
    echo '<script>window.location.href = "dashboard.php?error=access_denied";</script>';
    exit();
}

// معالجة الإجراءات
if ($_POST && isset($_POST['action'])) {
    if (in_array($userRole, ['super_admin', 'hr'])) {
        switch ($_POST['action']) {
            case 'create_payroll':
                try {
                    // فحص إذا كان الراتب موجود بالفعل
                    $stmt = $db->prepare("SELECT id FROM payroll WHERE employee_id = ? AND month = ? AND year = ?");
                    $stmt->execute([$_POST['employee_id'], $_POST['month'], $_POST['year']]);
                    
                    if ($stmt->fetchColumn()) {
                        $message = 'راتب هذا الموظف موجود بالفعل لهذا الشهر';
                        $messageType = 'error';
                    } else {
                        $basic = safeNumber($_POST['basic_salary']);
                        $allowances = safeNumber($_POST['allowances']);
                        $overtime = safeNumber($_POST['overtime_amount']);
                        $deductions = safeNumber($_POST['deductions']);
                        $netSalary = $basic + $allowances + $overtime - $deductions;
                        
                        $stmt = $db->prepare("
                            INSERT INTO payroll (employee_id, month, year, basic_salary, allowances, 
                                               overtime_amount, deductions, net_salary, status, notes, created_by) 
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ");
                        
                        $result = $stmt->execute([
                            $_POST['employee_id'],
                            $_POST['month'],
                            $_POST['year'],
                            $basic,
                            $allowances,
                            $overtime,
                            $deductions,
                            $netSalary,
                            'draft',
                            $_POST['notes'],
                            $_SESSION['user_id']
                        ]);
                        
                        if ($result) {
                            $message = 'تم إنشاء كشف الراتب بنجاح';
                            $messageType = 'success';
                        }
                    }
                } catch (Exception $e) {
                    $message = 'خطأ: ' . $e->getMessage();
                    $messageType = 'error';
                }
                break;

            case 'create_expense':
                try {
                    $amount = safeNumber($_POST['expense_amount']);
                    
                    $stmt = $db->prepare("
                        INSERT INTO expenses (category, description, amount, expense_date, month, year, 
                                           status, notes, created_by, receipt_path) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    
                    // معالجة رفع الملف
                    $receiptPath = null;
                    if (isset($_FILES['receipt']) && $_FILES['receipt']['error'] == 0) {
                        $uploadDir = 'uploads/receipts/';
                        if (!file_exists($uploadDir)) {
                            mkdir($uploadDir, 0777, true);
                        }
                        $fileName = time() . '_' . $_FILES['receipt']['name'];
                        $receiptPath = $uploadDir . $fileName;
                        move_uploaded_file($_FILES['receipt']['tmp_name'], $receiptPath);
                    }
                    
                    $result = $stmt->execute([
                        $_POST['expense_category'],
                        $_POST['expense_description'],
                        $amount,
                        $_POST['expense_date'],
                        $_POST['expense_month'],
                        $_POST['expense_year'],
                        'pending',
                        $_POST['expense_notes'],
                        $_SESSION['user_id'],
                        $receiptPath
                    ]);
                    
                    if ($result) {
                        $message = 'تم إضافة المصروف بنجاح';
                        $messageType = 'success';
                    }
                } catch (Exception $e) {
                    $message = 'خطأ: ' . $e->getMessage();
                    $messageType = 'error';
                }
                break;
                
            case 'update_status':
                try {
                    $stmt = $db->prepare("UPDATE payroll SET status = ?, payment_date = ? WHERE id = ?");
                    $paymentDate = $_POST['new_status'] == 'paid' ? date('Y-m-d') : null;
                    $result = $stmt->execute([$_POST['new_status'], $paymentDate, $_POST['payroll_id']]);
                    
                    if ($result) {
                        echo json_encode(['success' => true]);
                        exit();
                    }
                } catch (Exception $e) {
                    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
                    exit();
                }
                break;

            case 'update_expense_status':
                try {
                    $stmt = $db->prepare("UPDATE expenses SET status = ?, approved_date = ? WHERE id = ?");
                    $approvedDate = $_POST['new_status'] == 'approved' ? date('Y-m-d') : null;
                    $result = $stmt->execute([$_POST['new_status'], $approvedDate, $_POST['expense_id']]);
                    
                    if ($result) {
                        echo json_encode(['success' => true]);
                        exit();
                    }
                } catch (Exception $e) {
                    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
                    exit();
                }
                break;
                
            case 'bulk_approve':
                try {
                    $month = $_POST['bulk_month'];
                    $year = $_POST['bulk_year'];
                    
                    $stmt = $db->prepare("UPDATE payroll SET status = 'approved' WHERE month = ? AND year = ? AND status = 'draft'");
                    $result = $stmt->execute([$month, $year]);
                    
                    if ($result) {
                        $message = "تم اعتماد جميع الرواتب لشهر $month/$year";
                        $messageType = 'success';
                    }
                } catch (Exception $e) {
                    $message = 'خطأ: ' . $e->getMessage();
                    $messageType = 'error';
                }
                break;

            case 'bulk_approve_expenses':
                try {
                    $month = $_POST['bulk_month'];
                    $year = $_POST['bulk_year'];
                    
                    $stmt = $db->prepare("UPDATE expenses SET status = 'approved', approved_date = NOW() WHERE month = ? AND year = ? AND status = 'pending'");
                    $result = $stmt->execute([$month, $year]);
                    
                    if ($result) {
                        $message = "تم اعتماد جميع المصاريف لشهر $month/$year";
                        $messageType = 'success';
                    }
                } catch (Exception $e) {
                    $message = 'خطأ: ' . $e->getMessage();
                    $messageType = 'error';
                }
                break;
        }
    }
}

// التحقق من وجود جدول المصاريف وإنشاؤه إذا لم يكن موجوداً
try {
    $stmt = $db->query("SHOW TABLES LIKE 'expenses'");
    if ($stmt->rowCount() == 0) {
        $createExpensesTable = "
            CREATE TABLE expenses (
                id int(11) NOT NULL AUTO_INCREMENT,
                category varchar(100) NOT NULL,
                description text NOT NULL,
                amount decimal(10,2) NOT NULL,
                expense_date date NOT NULL,
                month int(2) NOT NULL,
                year int(4) NOT NULL,
                status enum('pending','approved','rejected') DEFAULT 'pending',
                notes text,
                receipt_path varchar(255),
                created_by int(11) NOT NULL,
                created_at timestamp DEFAULT CURRENT_TIMESTAMP,
                approved_date date NULL,
                PRIMARY KEY (id),
                KEY created_by (created_by),
                FOREIGN KEY (created_by) REFERENCES users(id)
            )
        ";
        $db->exec($createExpensesTable);
    }
} catch (Exception $e) {
    // إذا فشل إنشاء الجدول، نتجاهل الخطأ ونتابع
}

// جلب بيانات الرواتب والمصاريف
try {
    $currentMonth = $_GET['month'] ?? date('n');
    $currentYear = $_GET['year'] ?? date('Y');
    $activeTab = $_GET['tab'] ?? 'payroll';
    
    // جلب الرواتب
    $stmt = $db->prepare("
        SELECT p.*, u.name as employee_name, u.department, u.role 
        FROM payroll p 
        JOIN users u ON p.employee_id = u.id 
        WHERE p.month = ? AND p.year = ?
        ORDER BY u.name
    ");
    $stmt->execute([$currentMonth, $currentYear]);
    $payrollData = $stmt->fetchAll();
    
    // جلب المصاريف
    $stmt = $db->prepare("
        SELECT e.*, u.name as created_by_name 
        FROM expenses e 
        JOIN users u ON e.created_by = u.id 
        WHERE e.month = ? AND e.year = ?
        ORDER BY e.expense_date DESC
    ");
    $stmt->execute([$currentMonth, $currentYear]);
    $expenseData = $stmt->fetchAll();
    
    // جلب جميع المستخدمين للسوبر ادمن
    if ($userRole == 'super_admin') {
        $stmt = $db->query("SELECT id, name, department, role FROM users WHERE status = 'active' ORDER BY name");
    } else {
        // HR يرى الموظفين فقط
        $stmt = $db->query("SELECT id, name, department, role FROM users WHERE status = 'active' AND role = 'employee' ORDER BY name");
    }
    $employees = $stmt->fetchAll();
    
    // إحصائيات الرواتب
    $stmt = $db->prepare("
        SELECT 
            COUNT(*) as total_payrolls,
            SUM(COALESCE(net_salary, 0)) as total_amount,
            COUNT(CASE WHEN status = 'paid' THEN 1 END) as paid_count,
            COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved_count,
            COUNT(CASE WHEN status = 'draft' THEN 1 END) as draft_count
        FROM payroll 
        WHERE month = ? AND year = ?
    ");
    $stmt->execute([$currentMonth, $currentYear]);
    $payrollStats = $stmt->fetch();
    
    // إحصائيات المصاريف
    $stmt = $db->prepare("
        SELECT 
            COUNT(*) as total_expenses,
            SUM(COALESCE(amount, 0)) as total_amount,
            COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved_count,
            COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_count,
            COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected_count
        FROM expenses 
        WHERE month = ? AND year = ?
    ");
    $stmt->execute([$currentMonth, $currentYear]);
    $expenseStats = $stmt->fetch();
    
    // تنظيف الإحصائيات من null
    $payrollStats = [
        'total_payrolls' => safeNumber($payrollStats['total_payrolls']),
        'total_amount' => safeNumber($payrollStats['total_amount']),
        'paid_count' => safeNumber($payrollStats['paid_count']),
        'approved_count' => safeNumber($payrollStats['approved_count']),
        'draft_count' => safeNumber($payrollStats['draft_count'])
    ];
    
    $expenseStats = [
        'total_expenses' => safeNumber($expenseStats['total_expenses']),
        'total_amount' => safeNumber($expenseStats['total_amount']),
        'approved_count' => safeNumber($expenseStats['approved_count']),
        'pending_count' => safeNumber($expenseStats['pending_count']),
        'rejected_count' => safeNumber($expenseStats['rejected_count'])
    ];
    
} catch (Exception $e) {
    $payrollData = [];
    $expenseData = [];
    $employees = [];
    $payrollStats = ['total_payrolls' => 0, 'total_amount' => 0, 'paid_count' => 0, 'approved_count' => 0, 'draft_count' => 0];
    $expenseStats = ['total_expenses' => 0, 'total_amount' => 0, 'approved_count' => 0, 'pending_count' => 0, 'rejected_count' => 0];
    $message = 'خطأ في جلب البيانات: ' . $e->getMessage();
    $messageType = 'error';
}

$monthNames = [
    1 => 'يناير', 2 => 'فبراير', 3 => 'مارس', 4 => 'أبريل',
    5 => 'مايو', 6 => 'يونيو', 7 => 'يوليو', 8 => 'أغسطس',
    9 => 'سبتمبر', 10 => 'أكتوبر', 11 => 'نوفمبر', 12 => 'ديسمبر'
];

$expenseCategories = [
    'office_supplies' => 'مستلزمات مكتبية',
    'transportation' => 'مواصلات',
    'utilities' => 'فواتير (كهرباء، مياه، إنترنت)',
    'rent' => 'إيجار',
    'marketing' => 'تسويق وإعلان',
    'training' => 'تدريب وتطوير',
    'equipment' => 'معدات وأجهزة',
    'maintenance' => 'صيانة',
    'communications' => 'اتصالات',
    'meals' => 'وجبات',
    'travel' => 'سفر وإقامة',
    'other' => 'أخرى'
];
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>الرواتب والمصاريف - Xfera Media</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #e53935;
            --secondary-color: #424242;
            --success-color: #43a047;
            --warning-color: #fb8c00;
            --danger-color: #f44336;
            --info-color: #2196f3;
            --white: #ffffff;
            --gray-50: #fafafa;
            --gray-100: #f5f5f5;
            --gray-200: #eeeeee;
            --gray-300: #e0e0e0;
            --gray-400: #bdbdbd;
            --gray-500: #9e9e9e;
            --gray-600: #757575;
            --gray-700: #616161;
            --gray-800: #424242;
            --gray-900: #212121;
            --shadow: 0 2px 8px rgba(0,0,0,0.1);
            --shadow-lg: 0 10px 25px rgba(0,0,0,0.15);
            --border-radius: 12px;
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Cairo', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            line-height: 1.6;
        }

        .dashboard-container {
            display: flex;
            min-height: 100vh;
        }

        .main-content {
            flex: 1;
            padding: 20px;
        }

        .dashboard-content {
            max-width: 1400px;
            margin: 0 auto;
        }

        .page-header {
            background: linear-gradient(135deg, var(--primary-color) 0%, #d32f2f 100%);
            color: white;
            padding: 40px;
            border-radius: var(--border-radius);
            margin-bottom: 30px;
            box-shadow: var(--shadow-lg);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
        }

        .page-header h1 {
            margin: 0;
            font-size: 2.5rem;
            font-weight: 700;
            text-shadow: 0 2px 4px rgba(0,0,0,0.3);
        }

        .header-actions {
            display: flex;
            gap: 15px;
            align-items: center;
            flex-wrap: wrap;
        }

        .period-selector {
            display: flex;
            gap: 10px;
            background: rgba(255,255,255,0.2);
            padding: 10px;
            border-radius: var(--border-radius);
            backdrop-filter: blur(10px);
        }

        .period-selector select {
            padding: 12px 15px;
            border: none;
            border-radius: 8px;
            background: white;
            color: var(--gray-700);
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            min-width: 120px;
        }

        .period-selector select:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }

        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: var(--transition);
            position: relative;
            overflow: hidden;
            font-family: 'Cairo', sans-serif;
            font-size: 14px;
            white-space: nowrap;
        }

        .btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.2);
        }

        .btn:active {
            transform: translateY(-1px);
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary-color) 0%, #d32f2f 100%);
            color: white;
        }

        .btn-secondary {
            background: linear-gradient(135deg, var(--gray-600) 0%, var(--gray-700) 100%);
            color: white;
        }

        .btn-success {
            background: linear-gradient(135deg, var(--success-color) 0%, #388e3c 100%);
            color: white;
        }

        .btn-warning {
            background: linear-gradient(135deg, var(--warning-color) 0%, #f57c00 100%);
            color: white;
        }

        .btn-danger {
            background: linear-gradient(135deg, var(--danger-color) 0%, #d32f2f 100%);
            color: white;
        }

        .btn-info {
            background: linear-gradient(135deg, var(--info-color) 0%, #1976d2 100%);
            color: white;
        }

        .btn-sm {
            padding: 8px 16px;
            font-size: 12px;
        }

        .alert {
            padding: 20px;
            margin-bottom: 25px;
            border-radius: var(--border-radius);
            border-right: 5px solid currentColor;
            box-shadow: var(--shadow);
            display: flex;
            align-items: center;
            gap: 15px;
            font-weight: 600;
            animation: slideInDown 0.5s ease;
        }

        .alert-success {
            background: linear-gradient(135deg, rgba(67, 160, 71, 0.1) 0%, rgba(67, 160, 71, 0.05) 100%);
            color: var(--success-color);
            border-right-color: var(--success-color);
        }

        .alert-error {
            background: linear-gradient(135deg, rgba(244, 67, 54, 0.1) 0%, rgba(244, 67, 54, 0.05) 100%);
            color: var(--danger-color);
            border-right-color: var(--danger-color);
        }

        .tab-container {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow-lg);
            overflow: hidden;
            margin-bottom: 30px;
        }

        .tab-navigation {
            display: flex;
            background: linear-gradient(135deg, var(--gray-100) 0%, var(--gray-200) 100%);
            border-bottom: 1px solid var(--gray-300);
        }

        .tab-button {
            flex: 1;
            padding: 20px;
            background: none;
            border: none;
            color: var(--gray-600);
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            font-family: 'Cairo', sans-serif;
            font-size: 16px;
        }

        .tab-button:hover {
            background: rgba(229, 57, 53, 0.1);
            color: var(--primary-color);
        }

        .tab-button.active {
            background: white;
            color: var(--primary-color);
            box-shadow: 0 -3px 0 var(--primary-color);
        }

        .tab-button .badge {
            background: var(--danger-color);
            color: white;
            padding: 4px 8px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            min-width: 20px;
            text-align: center;
            animation: pulse 2s infinite;
        }

        .tab-content {
            display: none;
            padding: 40px;
            animation: fadeIn 0.5s ease;
        }

        .tab-content.active {
            display: block;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 25px;
            margin-bottom: 40px;
        }

        .stat-card {
            background: linear-gradient(135deg, white 0%, #f8f9fa 100%);
            padding: 30px;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            transition: var(--transition);
            border-left: 5px solid var(--primary-color);
            display: flex;
            align-items: center;
            gap: 20px;
            position: relative;
            overflow: hidden;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.4), transparent);
            transition: left 0.5s;
        }

        .stat-card:hover {
            transform: translateY(-10px);
            box-shadow: var(--shadow-lg);
        }

        .stat-card:hover::before {
            left: 100%;
        }

        .stat-icon {
            width: 70px;
            height: 70px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary-color) 0%, #d32f2f 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 2rem;
            box-shadow: 0 4px 15px rgba(229, 57, 53, 0.3);
        }

        .stat-info h3 {
            margin: 0 0 8px 0;
            font-size: 2rem;
            font-weight: 700;
            color: var(--gray-800);
        }

        .stat-info p {
            margin: 0;
            color: var(--gray-600);
            font-size: 0.95rem;
            font-weight: 500;
        }

        .tab-actions {
            display: flex;
            gap: 15px;
            margin-bottom: 30px;
            justify-content: flex-end;
            flex-wrap: wrap;
        }

        .table-container {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow-lg);
            overflow: hidden;
            overflow-x: auto;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1000px;
        }

        .data-table th {
            background: linear-gradient(135deg, var(--gray-100) 0%, var(--gray-200) 100%);
            padding: 20px 15px;
            text-align: right;
            font-weight: 700;
            color: var(--gray-700);
            border-bottom: 2px solid var(--gray-300);
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .data-table td {
            padding: 18px 15px;
            text-align: right;
            border-bottom: 1px solid var(--gray-200);
            vertical-align: middle;
        }

        .data-table tbody tr {
            transition: var(--transition);
            cursor: pointer;
        }

        .data-table tbody tr:nth-child(even) {
            background: rgba(248, 249, 250, 0.5);
        }

        .data-table tbody tr:hover {
            background: linear-gradient(135deg, rgba(229, 57, 53, 0.05) 0%, rgba(229, 57, 53, 0.02) 100%);
            transform: scale(1.01);
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }

        .data-table tfoot {
            background: linear-gradient(135deg, var(--gray-100) 0%, var(--gray-200) 100%);
            font-weight: 700;
        }

        .user-cell {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .user-cell i {
            color: var(--primary-color);
            font-size: 1.1rem;
        }

        .description-cell {
            max-width: 250px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .date-cell {
            font-family: 'Roboto', monospace;
            color: var(--gray-600);
            font-weight: 600;
        }

        .currency {
            font-family: 'Roboto', monospace;
            text-align: left;
            font-weight: 600;
            letter-spacing: 0.5px;
        }

        .currency.total {
            color: var(--primary-color);
            background: linear-gradient(135deg, rgba(229, 57, 53, 0.1) 0%, rgba(229, 57, 53, 0.05) 100%);
            border-radius: 8px;
            padding: 10px;
            font-weight: 700;
        }

        .status-badge, .role-badge, .category-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            position: relative;
            overflow: hidden;
        }

        .status-draft, .status-pending {
            background: linear-gradient(135deg, rgba(158, 158, 158, 0.2) 0%, rgba(158, 158, 158, 0.1) 100%);
            color: #757575;
        }

        .status-approved {
            background: linear-gradient(135deg, rgba(67, 160, 71, 0.2) 0%, rgba(67, 160, 71, 0.1) 100%);
            color: var(--success-color);
        }

        .status-paid {
            background: linear-gradient(135deg, rgba(67, 160, 71, 0.2) 0%, rgba(67, 160, 71, 0.1) 100%);
            color: var(--success-color);
            animation: shimmer 2s infinite;
        }

        .status-rejected {
            background: linear-gradient(135deg, rgba(244, 67, 54, 0.2) 0%, rgba(244, 67, 54, 0.1) 100%);
            color: var(--danger-color);
        }

        .role-super_admin {
            background: linear-gradient(135deg, rgba(156, 39, 176, 0.2) 0%, rgba(156, 39, 176, 0.1) 100%);
            color: #9c27b0;
        }

        .role-admin {
            background: linear-gradient(135deg, rgba(25, 118, 210, 0.2) 0%, rgba(25, 118, 210, 0.1) 100%);
            color: #1976d2;
        }

        .role-hr {
            background: linear-gradient(135deg, rgba(67, 160, 71, 0.2) 0%, rgba(67, 160, 71, 0.1) 100%);
            color: var(--success-color);
        }

        .role-sales {
            background: linear-gradient(135deg, rgba(251, 140, 0, 0.2) 0%, rgba(251, 140, 0, 0.1) 100%);
            color: var(--warning-color);
        }

        .role-employee {
            background: linear-gradient(135deg, rgba(96, 125, 139, 0.2) 0%, rgba(96, 125, 139, 0.1) 100%);
            color: #607d8b;
        }

        .category-badge {
            background: linear-gradient(135deg, rgba(33, 150, 243, 0.2) 0%, rgba(33, 150, 243, 0.1) 100%);
            color: var(--info-color);
        }

        .receipt-link {
            color: var(--info-color);
            text-decoration: none;
            font-size: 12px;
            display: flex;
            align-items: center;
            gap: 6px;
            background: linear-gradient(135deg, rgba(33, 150, 243, 0.1) 0%, rgba(33, 150, 243, 0.05) 100%);
            padding: 8px 12px;
            border-radius: 8px;
            transition: var(--transition);
            font-weight: 600;
        }

        .receipt-link:hover {
            background: linear-gradient(135deg, rgba(33, 150, 243, 0.2) 0%, rgba(33, 150, 243, 0.1) 100%);
            transform: scale(1.05);
        }

        .no-receipt {
            color: var(--gray-400);
            font-size: 12px;
            font-style: italic;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .no-data {
            text-align: center;
            padding: 80px 40px;
            color: var(--gray-500);
            background: linear-gradient(135deg, var(--gray-50) 0%, white 100%);
            border: 3px dashed var(--gray-300);
            border-radius: var(--border-radius);
            margin: 30px 0;
        }

        .no-data i {
            font-size: 5rem;
            margin-bottom: 25px;
            color: var(--gray-300);
        }

        .no-data h3 {
            color: var(--gray-600);
            margin: 20px 0;
            font-size: 1.5rem;
        }

        .no-data p {
            margin-bottom: 30px;
            font-size: 1.1rem;
        }

        .modal {
            display: none;
            position: fixed;
            z-index: 2000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.6);
            backdrop-filter: blur(5px);
            animation: fadeIn 0.3s ease;
        }

        .modal-content {
            background: white;
            margin: 3% auto;
            padding: 0;
            border-radius: var(--border-radius);
            width: 90%;
            max-width: 900px;
            max-height: 90vh;
            overflow: hidden;
            position: relative;
            animation: slideInUp 0.4s ease;
            box-shadow: var(--shadow-lg);
        }

        .modal-content h2 {
            background: linear-gradient(135deg, var(--primary-color) 0%, #d32f2f 100%);
            color: white;
            margin: 0;
            padding: 25px 40px;
            font-size: 1.5rem;
            font-weight: 700;
        }

        .modal-content form {
            padding: 40px;
            max-height: 70vh;
            overflow-y: auto;
        }

        .close {
            color: white;
            position: absolute;
            top: 25px;
            left: 25px;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
            z-index: 10;
            width: 35px;
            height: 35px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            background: rgba(255,255,255,0.2);
            transition: var(--transition);
        }

        .close:hover {
            background: rgba(255,255,255,0.3);
            transform: scale(1.1);
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 25px;
            margin-bottom: 25px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 700;
            color: var(--gray-700);
            font-size: 14px;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 15px;
            border: 2px solid var(--gray-300);
            border-radius: 10px;
            font-size: 14px;
            transition: var(--transition);
            box-sizing: border-box;
            font-family: 'Cairo', sans-serif;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 4px rgba(229, 57, 53, 0.1);
            outline: none;
            transform: translateY(-2px);
        }

        .form-group input[type="number"] {
            text-align: left;
            font-family: 'Roboto', monospace;
            font-weight: 600;
        }

        .form-group input[type="file"] {
            padding: 12px;
            border: 3px dashed var(--gray-300);
            border-radius: 10px;
            background: var(--gray-50);
            cursor: pointer;
        }

        .form-group input[type="file"]:hover {
            border-color: var(--primary-color);
            background: rgba(229, 57, 53, 0.05);
        }

        .form-group small {
            color: var(--gray-500);
            font-size: 0.85em;
            margin-top: 8px;
            display: block;
            font-style: italic;
        }

        .net-salary-display {
            padding: 20px;
            background: linear-gradient(135deg, var(--primary-color) 0%, #d32f2f 100%);
            border-radius: 10px;
            font-size: 1.3rem;
            font-weight: 700;
            color: white;
            text-align: center;
            font-family: 'Roboto', monospace;
            border: 3px solid rgba(229, 57, 53, 0.3);
            box-shadow: 0 4px 15px rgba(229, 57, 53, 0.2);
        }

        .form-actions {
            display: flex;
            gap: 20px;
            justify-content: flex-end;
            margin-top: 40px;
            padding-top: 25px;
            border-top: 2px solid var(--gray-200);
        }

        .loading-spinner {
            text-align: center;
            padding: 60px;
            color: var(--gray-500);
        }

        .loading-spinner i {
            font-size: 3rem;
            margin-bottom: 20px;
            animation: spin 1s linear infinite;
        }

        .expense-details {
            padding: 30px;
            background: linear-gradient(135deg, var(--gray-50) 0%, white 100%);
            border-radius: 10px;
            margin: 20px 0;
        }

        .expense-details h3 {
            margin-top: 0;
            color: var(--primary-color);
            font-size: 1.3rem;
        }

        .table-container::-webkit-scrollbar {
            height: 8px;
        }

        .table-container::-webkit-scrollbar-track {
            background: var(--gray-100);
            border-radius: 10px;
        }

        .table-container::-webkit-scrollbar-thumb {
            background: linear-gradient(135deg, var(--primary-color) 0%, #d32f2f 100%);
            border-radius: 10px;
        }

        .table-container::-webkit-scrollbar-thumb:hover {
            background: linear-gradient(135deg, #d32f2f 0%, #b71c1c 100%);
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(30px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes slideInUp {
            from {
                transform: translate(-50%, -40%) scale(0.8);
                opacity: 0;
            }
            to {
                transform: translate(-50%, -50%) scale(1);
                opacity: 1;
            }
        }

        @keyframes slideInDown {
            from {
                transform: translate3d(0, -100%, 0);
                visibility: visible;
            }
            to {
                transform: translate3d(0, 0, 0);
            }
        }

        @keyframes shimmer {
            0% { background-position: -1000px 0; }
            100% { background-position: 1000px 0; }
        }

        @keyframes pulse {
            0% {
                box-shadow: 0 0 0 0 rgba(244, 67, 54, 0.7);
            }
            70% {
                box-shadow: 0 0 0 10px rgba(244, 67, 54, 0);
            }
            100% {
                box-shadow: 0 0 0 0 rgba(244, 67, 54, 0);
            }
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        @media (max-width: 1200px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .data-table {
                font-size: 13px;
            }
        }

        @media (max-width: 768px) {
            .page-header {
                flex-direction: column;
                text-align: center;
                padding: 30px 20px;
            }

            .page-header h1 {
                font-size: 2rem;
            }

            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .header-actions {
                flex-direction: column;
                width: 100%;
            }
            
            .period-selector {
                flex-direction: column;
                width: 100%;
            }

            .period-selector select {
                width: 100%;
            }
            
            .tab-navigation {
                flex-direction: column;
            }
            
            .tab-button {
                border-bottom: 1px solid var(--gray-200);
                padding: 15px;
            }
            
            .tab-content {
                padding: 20px;
            }
            
            .data-table {
                font-size: 11px;
            }
            
            .data-table th,
            .data-table td {
                padding: 10px 8px;
            }
            
            .action-buttons {
                flex-direction: column;
                gap: 5px;
            }
            
            .btn-sm {
                padding: 6px 12px;
                font-size: 10px;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .modal-content {
                width: 95%;
                margin: 5% auto;
            }

            .modal-content form {
                padding: 20px;
            }

            .form-actions {
                flex-direction: column;
            }
        }

        @media print {
            .header-actions,
            .action-buttons,
            .btn,
            .tab-navigation,
            .tab-actions {
                display: none !important;
            }
            
            .tab-content {
                display: block !important;
                padding: 0;
            }
            
            .page-header {
                background: white !important;
                color: black !important;
                box-shadow: none !important;
            }
            
            body {
                background: white !important;
            }
        }

        .modal-open {
            overflow: hidden;
        }
    </style>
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
                    <h1>الرواتب والمصاريف - <?php echo $monthNames[$currentMonth] . ' ' . $currentYear; ?></h1>
                    <div class="header-actions">
                        <div class="period-selector">
                            <select id="monthSelect" onchange="changePeriod()">
                                <?php for ($m = 1; $m <= 12; $m++): ?>
                                    <option value="<?php echo $m; ?>" <?php echo $m == $currentMonth ? 'selected' : ''; ?>>
                                        <?php echo $monthNames[$m]; ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                            <select id="yearSelect" onchange="changePeriod()">
                                <?php for ($y = date('Y') - 2; $y <= date('Y') + 1; $y++): ?>
                                    <option value="<?php echo $y; ?>" <?php echo $y == $currentYear ? 'selected' : ''; ?>>
                                        <?php echo $y; ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        
                        <button class="btn btn-secondary" onclick="exportData()">
                            <i class="fas fa-download"></i>
                            تصدير البيانات
                        </button>
                    </div>
                </div>

                <div class="tab-container">
                    <div class="tab-navigation">
                        <button class="tab-button <?php echo $activeTab == 'payroll' ? 'active' : ''; ?>" onclick="switchTab('payroll')">
                            <i class="fas fa-money-bill-wave"></i>
                            الرواتب
                            <?php if ($payrollStats['draft_count'] > 0): ?>
                                <span class="badge"><?php echo $payrollStats['draft_count']; ?></span>
                            <?php endif; ?>
                        </button>
                        <button class="tab-button <?php echo $activeTab == 'expenses' ? 'active' : ''; ?>" onclick="switchTab('expenses')">
                            <i class="fas fa-receipt"></i>
                            المصاريف
                            <?php if ($expenseStats['pending_count'] > 0): ?>
                                <span class="badge"><?php echo $expenseStats['pending_count']; ?></span>
                            <?php endif; ?>
                        </button>
                    </div>

                    <!-- محتوى تبويب الرواتب -->
                    <div id="payroll-tab" class="tab-content <?php echo $activeTab == 'payroll' ? 'active' : ''; ?>">
                        <div class="stats-grid">
                            <div class="stat-card">
                                <div class="stat-icon">
                                    <i class="fas fa-users"></i>
                                </div>
                                <div class="stat-info">
                                    <h3><?php echo number_format($payrollStats['total_payrolls']); ?></h3>
                                    <p>إجمالي المستخدمين</p>
                                </div>
                            </div>
                            
                            <div class="stat-card">
                                <div class="stat-icon">
                                    <i class="fas fa-money-bill-wave"></i>
                                </div>
                                <div class="stat-info">
                                    <h3><?php echo formatCurrency($payrollStats['total_amount']); ?></h3>
                                    <p>إجمالي الرواتب</p>
                                </div>
                            </div>
                            
                            <div class="stat-card">
                                <div class="stat-icon">
                                    <i class="fas fa-check-circle"></i>
                                </div>
                                <div class="stat-info">
                                    <h3><?php echo number_format($payrollStats['paid_count']); ?></h3>
                                    <p>رواتب مدفوعة</p>
                                </div>
                            </div>
                            
                            <div class="stat-card">
                                <div class="stat-icon">
                                    <i class="fas fa-clock"></i>
                                </div>
                                <div class="stat-info">
                                    <h3><?php echo number_format($payrollStats['draft_count']); ?></h3>
                                    <p>في الانتظار</p>
                                </div>
                            </div>
                        </div>

                        <div class="tab-actions">
                            <?php if ($payrollStats['draft_count'] > 0): ?>
                            <button class="btn btn-warning" onclick="bulkApprove('payroll')">
                                <i class="fas fa-check-double"></i>
                                اعتماد الكل (<?php echo $payrollStats['draft_count']; ?>)
                            </button>
                            <?php endif; ?>
                            
                            <button class="btn btn-primary" onclick="openModal('addPayrollModal')">
                                <i class="fas fa-plus"></i>
                                إضافة راتب
                            </button>
                        </div>

                        <div class="table-container">
                            <?php if (empty($payrollData)): ?>
                                <div class="no-data">
                                    <i class="fas fa-money-bill-wave"></i>
                                    <h3>لا توجد رواتب لهذا الشهر</h3>
                                    <p>ابدأ بإضافة رواتب المستخدمين</p>
                                    <button class="btn btn-primary" onclick="openModal('addPayrollModal')">
                                        <i class="fas fa-plus"></i>
                                        إضافة راتب جديد
                                    </button>
                                </div>
                            <?php else: ?>
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>الاسم</th>
                                            <th>القسم</th>
                                            <th>الدور</th>
                                            <th>الراتب الأساسي</th>
                                            <th>البدلات</th>
                                            <th>الساعات الإضافية</th>
                                            <th>الخصومات</th>
                                            <th>صافي الراتب</th>
                                            <th>الحالة</th>
                                            <th>الإجراءات</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($payrollData as $payroll): ?>
                                            <tr>
                                                <td>
                                                    <div class="user-cell">
                                                        <i class="fas fa-user"></i>
                                                        <span><?php echo htmlspecialchars($payroll['employee_name']); ?></span>
                                                    </div>
                                                </td>
                                                <td><?php echo htmlspecialchars($payroll['department'] ?? 'غير محدد'); ?></td>
                                                <td>
                                                    <span class="role-badge role-<?php echo $payroll['role']; ?>">
                                                        <?php 
                                                        $roleNames = [
                                                            'super_admin' => 'مدير عام',
                                                            'admin' => 'مدير',
                                                            'hr' => 'موارد بشرية',
                                                            'sales' => 'مبيعات',
                                                            'employee' => 'موظف'
                                                        ];
                                                        echo $roleNames[$payroll['role']] ?? $payroll['role']; 
                                                        ?>
                                                    </span>
                                                </td>
                                                <td class="currency"><?php echo formatCurrency($payroll['basic_salary']); ?></td>
                                                <td class="currency"><?php echo formatCurrency($payroll['allowances']); ?></td>
                                                <td class="currency"><?php echo formatCurrency($payroll['overtime_amount']); ?></td>
                                                <td class="currency"><?php echo formatCurrency($payroll['deductions']); ?></td>
                                                <td class="currency total"><?php echo formatCurrency($payroll['net_salary']); ?></td>
                                                <td>
                                                    <span class="status-badge status-<?php echo $payroll['status']; ?>">
                                                        <?php 
                                                        $statusNames = [
                                                            'draft' => 'مسودة',
                                                            'approved' => 'معتمد',
                                                            'paid' => 'مدفوع'
                                                        ];
                                                        echo $statusNames[$payroll['status']] ?? $payroll['status']; 
                                                        ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="action-buttons">
                                                        <button class="btn btn-secondary btn-sm" onclick="viewPayrollDetails(<?php echo $payroll['id']; ?>)" title="عرض">
                                                            <i class="fas fa-eye"></i>
                                                        </button>
                                                        
                                                        <?php if ($payroll['status'] == 'draft'): ?>
                                                            <button class="btn btn-success btn-sm" onclick="updatePayrollStatus(<?php echo $payroll['id']; ?>, 'approved')" title="اعتماد">
                                                                <i class="fas fa-check"></i>
                                                            </button>
                                                        <?php elseif ($payroll['status'] == 'approved'): ?>
                                                            <button class="btn btn-primary btn-sm" onclick="updatePayrollStatus(<?php echo $payroll['id']; ?>, 'paid')" title="تأكيد الدفع">
                                                                <i class="fas fa-dollar-sign"></i>
                                                            </button>
                                                        <?php endif; ?>
                                                        
                                                        <button class="btn btn-info btn-sm" onclick="printPayslip(<?php echo $payroll['id']; ?>)" title="طباعة">
                                                            <i class="fas fa-print"></i>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                    <tfoot>
                                        <tr>
                                            <td colspan="7"><strong>الإجمالي:</strong></td>
                                            <td class="currency total"><strong><?php echo formatCurrency($payrollStats['total_amount']); ?></strong></td>
                                            <td colspan="2"></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- محتوى تبويب المصاريف -->
                    <div id="expenses-tab" class="tab-content <?php echo $activeTab == 'expenses' ? 'active' : ''; ?>">
                        <div class="stats-grid">
                            <div class="stat-card">
                                <div class="stat-icon">
                                    <i class="fas fa-receipt"></i>
                                </div>
                                <div class="stat-info">
                                    <h3><?php echo number_format($expenseStats['total_expenses']); ?></h3>
                                    <p>إجمالي المصاريف</p>
                                </div>
                            </div>
                            
                            <div class="stat-card">
                                <div class="stat-icon">
                                    <i class="fas fa-money-bill"></i>
                                </div>
                                <div class="stat-info">
                                    <h3><?php echo formatCurrency($expenseStats['total_amount']); ?></h3>
                                    <p>إجمالي المبلغ</p>
                                </div>
                            </div>
                            
                            <div class="stat-card">
                                <div class="stat-icon">
                                    <i class="fas fa-check-circle"></i>
                                </div>
                                <div class="stat-info">
                                    <h3><?php echo number_format($expenseStats['approved_count']); ?></h3>
                                    <p>معتمدة</p>
                                </div>
                            </div>
                            
                            <div class="stat-card">
                                <div class="stat-icon">
                                    <i class="fas fa-clock"></i>
                                </div>
                                <div class="stat-info">
                                    <h3><?php echo number_format($expenseStats['pending_count']); ?></h3>
                                    <p>في الانتظار</p>
                                </div>
                            </div>
                        </div>

                        <div class="tab-actions">
                            <?php if ($expenseStats['pending_count'] > 0): ?>
                            <button class="btn btn-warning" onclick="bulkApprove('expenses')">
                                <i class="fas fa-check-double"></i>
                                اعتماد الكل (<?php echo $expenseStats['pending_count']; ?>)
                            </button>
                            <?php endif; ?>
                            
                            <button class="btn btn-primary" onclick="openModal('addExpenseModal')">
                                <i class="fas fa-plus"></i>
                                إضافة مصروف
                            </button>
                        </div>

                        <div class="table-container">
                            <?php if (empty($expenseData)): ?>
                                <div class="no-data">
                                    <i class="fas fa-receipt"></i>
                                    <h3>لا توجد مصاريف لهذا الشهر</h3>
                                    <p>ابدأ بإضافة المصاريف</p>
                                    <button class="btn btn-primary" onclick="openModal('addExpenseModal')">
                                        <i class="fas fa-plus"></i>
                                        إضافة مصروف جديد
                                    </button>
                                </div>
                            <?php else: ?>
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>التاريخ</th>
                                            <th>الفئة</th>
                                            <th>الوصف</th>
                                            <th>المبلغ</th>
                                            <th>الإيصال</th>
                                            <th>تم الإنشاء بواسطة</th>
                                            <th>الحالة</th>
                                            <th>الإجراءات</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($expenseData as $expense): ?>
                                            <tr>
                                                <td class="date-cell"><?php echo date('Y/m/d', strtotime($expense['expense_date'])); ?></td>
                                                <td>
                                                    <span class="category-badge">
                                                        <?php echo $expenseCategories[$expense['category']] ?? $expense['category']; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="description-cell">
                                                        <?php echo htmlspecialchars(substr($expense['description'], 0, 50)); ?>
                                                        <?php if (strlen($expense['description']) > 50): ?>...<?php endif; ?>
                                                    </div>
                                                </td>
                                                <td class="currency total"><?php echo formatCurrency($expense['amount']); ?></td>
                                                <td>
                                                    <?php if ($expense['receipt_path']): ?>
                                                        <a href="<?php echo $expense['receipt_path']; ?>" target="_blank" class="receipt-link">
                                                            <i class="fas fa-file-image"></i>
                                                            عرض الإيصال
                                                        </a>
                                                    <?php else: ?>
                                                        <span class="no-receipt">لا يوجد إيصال</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?php echo htmlspecialchars($expense['created_by_name']); ?></td>
                                                <td>
                                                    <span class="status-badge status-<?php echo $expense['status']; ?>">
                                                        <?php 
                                                        $expenseStatusNames = [
                                                            'pending' => 'في الانتظار',
                                                            'approved' => 'معتمد',
                                                            'rejected' => 'مرفوض'
                                                        ];
                                                        echo $expenseStatusNames[$expense['status']] ?? $expense['status']; 
                                                        ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="action-buttons">
                                                        <button class="btn btn-secondary btn-sm" onclick="viewExpenseDetails(<?php echo $expense['id']; ?>)" title="عرض التفاصيل">
                                                            <i class="fas fa-eye"></i>
                                                        </button>
                                                        
                                                        <?php if ($expense['status'] == 'pending'): ?>
                                                            <button class="btn btn-success btn-sm" onclick="updateExpenseStatus(<?php echo $expense['id']; ?>, 'approved')" title="اعتماد">
                                                                <i class="fas fa-check"></i>
                                                            </button>
                                                            <button class="btn btn-danger btn-sm" onclick="updateExpenseStatus(<?php echo $expense['id']; ?>, 'rejected')" title="رفض">
                                                                <i class="fas fa-times"></i>
                                                            </button>
                                                        <?php endif; ?>
                                                        
                                                        <button class="btn btn-info btn-sm" onclick="printExpense(<?php echo $expense['id']; ?>)" title="طباعة">
                                                            <i class="fas fa-print"></i>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                    <tfoot>
                                        <tr>
                                            <td colspan="3"><strong>الإجمالي:</strong></td>
                                            <td class="currency total"><strong><?php echo formatCurrency($expenseStats['total_amount']); ?></strong></td>
                                            <td colspan="4"></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Add Payroll Modal -->
    <div id="addPayrollModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('addPayrollModal')">&times;</span>
            <h2>إضافة راتب جديد</h2>
            <form method="POST" id="payrollForm">
                <input type="hidden" name="action" value="create_payroll">
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="employee_id">المستخدم</label>
                        <select id="employee_id" name="employee_id" required>
                            <option value="">اختر المستخدم</option>
                            <?php foreach ($employees as $employee): ?>
                                <option value="<?php echo $employee['id']; ?>">
                                    <?php echo htmlspecialchars($employee['name']); ?> - 
                                    <?php echo htmlspecialchars($employee['department'] ?? 'غير محدد'); ?> -
                                    <?php 
                                    $roleNames = [
                                        'super_admin' => 'مدير عام',
                                        'admin' => 'مدير',
                                        'hr' => 'موارد بشرية',
                                        'sales' => 'مبيعات',
                                        'employee' => 'موظف'
                                    ];
                                    echo $roleNames[$employee['role']] ?? $employee['role']; 
                                    ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="month">الشهر</label>
                        <select id="month" name="month" required>
                            <?php for ($m = 1; $m <= 12; $m++): ?>
                                <option value="<?php echo $m; ?>" <?php echo $m == $currentMonth ? 'selected' : ''; ?>>
                                    <?php echo $monthNames[$m]; ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="year">السنة</label>
                        <select id="year" name="year" required>
                            <?php for ($y = date('Y') - 1; $y <= date('Y') + 1; $y++): ?>
                                <option value="<?php echo $y; ?>" <?php echo $y == $currentYear ? 'selected' : ''; ?>>
                                    <?php echo $y; ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="basic_salary">الراتب الأساسي (جنيه)</label>
                        <input type="number" id="basic_salary" name="basic_salary" step="0.01" min="0" required oninput="calculateNet()">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="allowances">البدلات (جنيه)</label>
                        <input type="number" id="allowances" name="allowances" step="0.01" min="0" value="0" oninput="calculateNet()">
                    </div>
                    <div class="form-group">
                        <label for="overtime_amount">مبلغ الساعات الإضافية (جنيه)</label>
                        <input type="number" id="overtime_amount" name="overtime_amount" step="0.01" min="0" value="0" oninput="calculateNet()">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="deductions">الخصومات (جنيه)</label>
                        <input type="number" id="deductions" name="deductions" step="0.01" min="0" value="0" oninput="calculateNet()">
                    </div>
                    <div class="form-group">
                        <label>صافي الراتب</label>
                        <div class="net-salary-display" id="netSalaryDisplay">0 جنيه</div>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="notes">ملاحظات</label>
                    <textarea id="notes" name="notes" rows="3"></textarea>
                </div>
                
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('addPayrollModal')">إلغاء</button>
                    <button type="submit" class="btn btn-primary">إضافة الراتب</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Add Expense Modal -->
    <div id="addExpenseModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('addExpenseModal')">&times;</span>
            <h2>إضافة مصروف جديد</h2>
            <form method="POST" id="expenseForm" enctype="multipart/form-data">
                <input type="hidden" name="action" value="create_expense">
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="expense_category">الفئة</label>
                        <select id="expense_category" name="expense_category" required>
                            <option value="">اختر الفئة</option>
                            <?php foreach ($expenseCategories as $key => $category): ?>
                                <option value="<?php echo $key; ?>"><?php echo $category; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="expense_amount">المبلغ (جنيه)</label>
                        <input type="number" id="expense_amount" name="expense_amount" step="0.01" min="0" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="expense_date">تاريخ المصروف</label>
                        <input type="date" id="expense_date" name="expense_date" required value="<?php echo date('Y-m-d'); ?>">
                    </div>
                    <div class="form-group">
                        <label for="receipt">الإيصال</label>
                        <input type="file" id="receipt" name="receipt" accept="image/*,.pdf">
                        <small>يمكنك رفع صورة أو ملف PDF للإيصال</small>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="expense_month">الشهر</label>
                        <select id="expense_month" name="expense_month" required>
                            <?php for ($m = 1; $m <= 12; $m++): ?>
                                <option value="<?php echo $m; ?>" <?php echo $m == $currentMonth ? 'selected' : ''; ?>>
                                    <?php echo $monthNames[$m]; ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="expense_year">السنة</label>
                        <select id="expense_year" name="expense_year" required>
                            <?php for ($y = date('Y') - 1; $y <= date('Y') + 1; $y++): ?>
                                <option value="<?php echo $y; ?>" <?php echo $y == $currentYear ? 'selected' : ''; ?>>
                                    <?php echo $y; ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="expense_description">الوصف</label>
                    <textarea id="expense_description" name="expense_description" rows="3" required placeholder="اكتب وصف مفصل للمصروف..."></textarea>
                </div>
                
                <div class="form-group">
                    <label for="expense_notes">ملاحظات إضافية</label>
                    <textarea id="expense_notes" name="expense_notes" rows="2"></textarea>
                </div>
                
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('addExpenseModal')">إلغاء</button>
                    <button type="submit" class="btn btn-primary">إضافة المصروف</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Expense Details Modal -->
    <div id="expenseDetailsModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('expenseDetailsModal')">&times;</span>
            <h2>تفاصيل المصروف</h2>
            <div id="expenseDetailsContent">
                <!-- محتوى التفاصيل سيتم تحميله بواسطة JavaScript -->
            </div>
        </div>
    </div>

    <script src="assets/js/dashboard.js"></script>
    <script>
        function changePeriod() {
            const month = document.getElementById('monthSelect').value;
            const year = document.getElementById('yearSelect').value;
            const activeTab = document.querySelector('.tab-button.active').getAttribute('onclick').match(/switchTab\('(.+)'\)/)[1];
            window.location.href = `payroll.php?month=${month}&year=${year}&tab=${activeTab}`;
        }
        
        function switchTab(tabName) {
            document.querySelectorAll('.tab-content').forEach(tab => tab.classList.remove('active'));
            document.querySelectorAll('.tab-button').forEach(btn => btn.classList.remove('active'));
            
            document.getElementById(tabName + '-tab').classList.add('active');
            document.querySelector(`[onclick="switchTab('${tabName}')"]`).classList.add('active');
            
            const month = document.getElementById('monthSelect').value;
            const year = document.getElementById('yearSelect').value;
            window.history.pushState({}, '', `payroll.php?month=${month}&year=${year}&tab=${tabName}`);
        }
        
        function calculateNet() {
            const basic = parseFloat(document.getElementById('basic_salary').value) || 0;
            const allowances = parseFloat(document.getElementById('allowances').value) || 0;
            const overtime = parseFloat(document.getElementById('overtime_amount').value) || 0;
            const deductions = parseFloat(document.getElementById('deductions').value) || 0;
            
            const net = basic + allowances + overtime - deductions;
            document.getElementById('netSalaryDisplay').textContent = new Intl.NumberFormat('ar-EG').format(net) + ' جنيه';
        }
        
        function updatePayrollStatus(payrollId, newStatus) {
            if (confirm(`هل أنت متأكد من تغيير الحالة؟`)) {
                fetch(window.location.href, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `action=update_status&payroll_id=${payrollId}&new_status=${newStatus}`
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        location.reload();
                    } else {
                        alert('خطأ في تحديث الحالة');
                    }
                });
            }
        }
        
        function updateExpenseStatus(expenseId, newStatus) {
            const statusText = newStatus === 'approved' ? 'اعتماد' : 'رفض';
            if (confirm(`هل أنت متأكد من ${statusText} هذا المصروف؟`)) {
                fetch(window.location.href, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `action=update_expense_status&expense_id=${expenseId}&new_status=${newStatus}`
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        location.reload();
                    } else {
                        alert('خطأ في تحديث الحالة');
                    }
                });
            }
        }
        
        function bulkApprove(type) {
            const typeText = type === 'payroll' ? 'الرواتب' : 'المصاريف';
            if (confirm(`هل تريد اعتماد جميع ${typeText} في الانتظار؟`)) {
                const form = document.createElement('form');
                form.method = 'POST';
                const action = type === 'payroll' ? 'bulk_approve' : 'bulk_approve_expenses';
                form.innerHTML = `
                    <input type="hidden" name="action" value="${action}">
                    <input type="hidden" name="bulk_month" value="<?php echo $currentMonth; ?>">
                    <input type="hidden" name="bulk_year" value="<?php echo $currentYear; ?>">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        function viewPayrollDetails(payrollId) {
            window.open(`payroll-details.php?id=${payrollId}`, '_blank');
        }
        
        function viewExpenseDetails(expenseId) {
            const modal = document.getElementById('expenseDetailsModal');
            const content = document.getElementById('expenseDetailsContent');
            
            content.innerHTML = `
                <div class="loading-spinner">
                    <i class="fas fa-spinner fa-spin"></i>
                    جاري تحميل التفاصيل...
                </div>
            `;
            
            openModal('expenseDetailsModal');
            
            setTimeout(() => {
                content.innerHTML = `
                    <div class="expense-details">
                        <h3>تفاصيل المصروف #${expenseId}</h3>
                        <p><strong>معرف المصروف:</strong> ${expenseId}</p>
                        <p><strong>الحالة:</strong> تم تحميل التفاصيل بنجاح</p>
                        <p>يمكنك هنا عرض تفاصيل أكثر عن المصروف من قاعدة البيانات.</p>
                    </div>
                `;
            }, 1000);
        }
        
        function printPayslip(payrollId) {
            window.open(`payslip.php?id=${payrollId}`, '_blank');
        }
        
        function printExpense(expenseId) {
            window.open(`expense-receipt.php?id=${expenseId}`, '_blank');
        }
        
        function exportData() {
            const month = <?php echo $currentMonth; ?>;
            const year = <?php echo $currentYear; ?>;
            const activeTab = document.querySelector('.tab-button.active').getAttribute('onclick').match(/switchTab\('(.+)'\)/)[1];
            
            if (activeTab === 'payroll') {
                window.open(`export-payroll.php?month=${month}&year=${year}`, '_blank');
            } else {
                window.open(`export-expenses.php?month=${month}&year=${year}`, '_blank');
            }
        }
        
        document.getElementById('expense_date')?.addEventListener('change', function() {
            const date = new Date(this.value);
            const month = date.getMonth() + 1;
            const year = date.getFullYear();
            
            document.getElementById('expense_month').value = month;
            document.getElementById('expense_year').value = year;
        });
        
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 300);
            });
        }, 5000);
        
        document.addEventListener('DOMContentLoaded', function() {
            const urlParams = new URLSearchParams(window.location.search);
            const activeTab = urlParams.get('tab') || 'payroll';
            switchTab(activeTab);
        });
        
        function openModal(modalId) {
            document.getElementById(modalId).style.display = 'block';
            document.body.classList.add('modal-open');
        }
        
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
            document.body.classList.remove('modal-open');
        }
        
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
                document.body.classList.remove('modal-open');
            }
        }
    </script>
</body>
</html>