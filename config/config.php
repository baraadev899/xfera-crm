
<?php
// Database configuration
define('DB_HOST', '127.0.0.1:3306');
define('DB_NAME', 'u318033259_xferacrm');
define('DB_USER', 'u318033259_yasser22');
define('DB_PASS', 'i8nGWpMykl>H');

// Application settings
define('APP_NAME', 'Xfera Media Operations System');
define('APP_VERSION', '1.0.0');
define('APP_URL', 'https://crm.xfera-media.com/');

// File upload settings
define('UPLOAD_DIR', 'uploads/');
define('MAX_FILE_SIZE', 10 * 1024 * 1024); // 10MB
define('ALLOWED_EXTENSIONS', ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx', 'xls', 'xlsx']);

// Email settings
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USERNAME', 'your-email@gmail.com');
define('SMTP_PASSWORD', 'your-app-password');
define('SMTP_FROM_EMAIL', 'noreply@xferamedia.com');
define('SMTP_FROM_NAME', 'Xfera Media System');

// Timezone
date_default_timezone_set('Asia/Riyadh');

// Error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// CORS settings
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}
?>
