
<?php
session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'classes/User.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (empty($email) || empty($password)) {
        $error = 'البريد الإلكتروني وكلمة المرور مطلوبان';
    } else {
        try {
            $database = new Database();
            $db = $database->getConnection();
            
            if ($db) {
                $user = new User($db);
                $loginResult = $user->login($email, $password);
                
                if ($loginResult['success']) {
                    $_SESSION['user_id'] = $loginResult['user']['id'];
                    $_SESSION['user_name'] = $loginResult['user']['name'];
                    $_SESSION['user_email'] = $loginResult['user']['email'];
                    $_SESSION['user_role'] = $loginResult['user']['role'];
                    $_SESSION['user_avatar'] = $loginResult['user']['avatar'] ?? 'assets/images/default-avatar.png';
                    $_SESSION['logged_in'] = true;
                    
                    header('Location: dashboard.php');
                    exit();
                } else {
                    $error = $loginResult['message'];
                }
            } else {
                $error = 'فشل في الاتصال بقاعدة البيانات';
            }
        } catch (Exception $e) {
            $error = 'خطأ في النظام: ' . $e->getMessage();
        }
    }
}
?>
