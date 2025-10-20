<?php
class User {
    private $conn;
    private $table = 'users';
    
    // تعريف ثابت تكلفة التشفير
    private const PASSWORD_HASH_COST = 12;
    
    public function __construct($db) {
        $this->conn = $db;
    }
    
    public function login($email, $password) {
        try {
            $query = "SELECT id, name, email, password, role, avatar, status, created_at 
                     FROM " . $this->table . " 
                     WHERE email = :email AND status = 'active'";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':email', $email);
            $stmt->execute();
            
            if ($stmt->rowCount() == 1) {
                $user = $stmt->fetch();
                
                if (password_verify($password, $user['password'])) {
                    // Update last login
                    $this->updateLastLogin($user['id']);
                    
                    // Remove password from response
                    unset($user['password']);
                    
                    return [
                        'success' => true,
                        'user' => $user
                    ];
                } else {
                    return [
                        'success' => false,
                        'message' => 'كلمة المرور غير صحيحة'
                    ];
                }
            } else {
                return [
                    'success' => false,
                    'message' => 'البريد الإلكتروني غير موجود أو الحساب غير مفعل'
                ];
            }
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'خطأ في قاعدة البيانات: ' . $e->getMessage()
            ];
        }
    }
    
    public function create($data) {
        try {
            $query = "INSERT INTO " . $this->table . " 
                     (name, email, password, role, department, phone, avatar, status) 
                     VALUES (:name, :email, :password, :role, :department, :phone, :avatar, :status)";
            
            $stmt = $this->conn->prepare($query);
            
            // استخدام الثابت المحلي بدلاً من الثابت العام
            $hashedPassword = password_hash($data['password'], PASSWORD_DEFAULT, ['cost' => self::PASSWORD_HASH_COST]);
            
            $stmt->bindParam(':name', $data['name']);
            $stmt->bindParam(':email', $data['email']);
            $stmt->bindParam(':password', $hashedPassword);
            $stmt->bindParam(':role', $data['role']);
            $stmt->bindParam(':department', $data['department']);
            $stmt->bindParam(':phone', $data['phone']);
            $stmt->bindParam(':avatar', $data['avatar']);
            $stmt->bindParam(':status', $data['status']);
            
            if ($stmt->execute()) {
                $userId = $this->conn->lastInsertId();
                $this->logActivity($userId, 'user_created', 'تم إنشاء حساب جديد');
                
                return [
                    'success' => true,
                    'message' => 'تم إنشاء المستخدم بنجاح',
                    'user_id' => $userId
                ];
            } else {
                return [
                    'success' => false,
                    'message' => 'فشل في إنشاء المستخدم'
                ];
            }
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'خطأ في قاعدة البيانات: ' . $e->getMessage()
            ];
        }
    }
    
    public function getAll($limit = 50, $offset = 0) {
        try {
            $query = "SELECT id, name, email, role, department, phone, avatar, status, last_login, created_at 
                     FROM " . $this->table . " 
                     ORDER BY created_at DESC 
                     LIMIT :limit OFFSET :offset";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindParam(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            
            return $stmt->fetchAll();
        } catch (Exception $e) {
            throw new Exception('خطأ في جلب المستخدمين: ' . $e->getMessage());
        }
    }
    
    public function getById($id) {
        try {
            $query = "SELECT id, name, email, role, department, phone, avatar, status, last_login, created_at 
                     FROM " . $this->table . " 
                     WHERE id = :id";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':id', $id);
            $stmt->execute();
            
            return $stmt->fetch();
        } catch (Exception $e) {
            throw new Exception('خطأ في جلب المستخدم: ' . $e->getMessage());
        }
    }
    
    public function update($id, $data) {
        try {
            $query = "UPDATE " . $this->table . " 
                     SET name = :name, email = :email, role = :role, 
                         department = :department, phone = :phone, status = :status";
            
            if (!empty($data['password'])) {
                $query .= ", password = :password";
            }
            
            if (!empty($data['avatar'])) {
                $query .= ", avatar = :avatar";
            }
            
            $query .= " WHERE id = :id";
            
            $stmt = $this->conn->prepare($query);
            
            $stmt->bindParam(':id', $id);
            $stmt->bindParam(':name', $data['name']);
            $stmt->bindParam(':email', $data['email']);
            $stmt->bindParam(':role', $data['role']);
            $stmt->bindParam(':department', $data['department']);
            $stmt->bindParam(':phone', $data['phone']);
            $stmt->bindParam(':status', $data['status']);
            
            if (!empty($data['password'])) {
                $hashedPassword = password_hash($data['password'], PASSWORD_DEFAULT, ['cost' => self::PASSWORD_HASH_COST]);
                $stmt->bindParam(':password', $hashedPassword);
            }
            
            if (!empty($data['avatar'])) {
                $stmt->bindParam(':avatar', $data['avatar']);
            }
            
            if ($stmt->execute()) {
                $this->logActivity($id, 'user_updated', 'تم تحديث بيانات المستخدم');
                
                return [
                    'success' => true,
                    'message' => 'تم تحديث المستخدم بنجاح'
                ];
            } else {
                return [
                    'success' => false,
                    'message' => 'فشل في تحديث المستخدم'
                ];
            }
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'خطأ في قاعدة البيانات: ' . $e->getMessage()
            ];
        }
    }
    
    public function delete($id) {
        try {
            $query = "UPDATE " . $this->table . " SET status = 'deleted' WHERE id = :id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':id', $id);
            
            if ($stmt->execute()) {
                $this->logActivity($id, 'user_deleted', 'تم حذف المستخدم');
                
                return [
                    'success' => true,
                    'message' => 'تم حذف المستخدم بنجاح'
                ];
            } else {
                return [
                    'success' => false,
                    'message' => 'فشل في حذف المستخدم'
                ];
            }
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'خطأ في قاعدة البيانات: ' . $e->getMessage()
            ];
        }
    }
    
    private function updateLastLogin($userId) {
        try {
            $query = "UPDATE " . $this->table . " SET last_login = NOW() WHERE id = :id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':id', $userId);
            $stmt->execute();
        } catch (Exception $e) {
            // Log error but don't fail login
            error_log('Failed to update last login: ' . $e->getMessage());
        }
    }
    
    public function logActivity($userId, $action, $description, $metadata = null) {
        try {
            // التحقق من وجود جدول audit_logs أولاً
            $checkTable = "SHOW TABLES LIKE 'audit_logs'";
            $stmt = $this->conn->prepare($checkTable);
            $stmt->execute();
            
            if ($stmt->rowCount() == 0) {
                // إنشاء جدول audit_logs إذا لم يكن موجوداً
                $createTable = "
                    CREATE TABLE audit_logs (
                        id int(11) NOT NULL AUTO_INCREMENT,
                        user_id int(11) NOT NULL,
                        action varchar(100) NOT NULL,
                        description text,
                        metadata text,
                        ip_address varchar(45),
                        user_agent text,
                        created_at timestamp DEFAULT CURRENT_TIMESTAMP,
                        PRIMARY KEY (id),
                        KEY user_id (user_id),
                        FOREIGN KEY (user_id) REFERENCES users(id)
                    )
                ";
                $this->conn->exec($createTable);
            }
            
            $query = "INSERT INTO audit_logs (user_id, action, description, metadata, ip_address, user_agent) 
                     VALUES (:user_id, :action, :description, :metadata, :ip_address, :user_agent)";
            
            $stmt = $this->conn->prepare($query);
            
            // إصلاح المشكلة: إنشاء متغيرات منفصلة
            $metadataJson = json_encode($metadata);
            $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
            $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
            
            $stmt->bindParam(':user_id', $userId);
            $stmt->bindParam(':action', $action);
            $stmt->bindParam(':description', $description);
            $stmt->bindParam(':metadata', $metadataJson);
            $stmt->bindParam(':ip_address', $ipAddress);
            $stmt->bindParam(':user_agent', $userAgent);
            
            $stmt->execute();
        } catch (Exception $e) {
            error_log('Failed to log activity: ' . $e->getMessage());
        }
    }
    
    // دوال مساعدة إضافية
    public function getUsersByRole($role) {
        try {
            $query = "SELECT id, name, email, department, phone, status, created_at 
                     FROM " . $this->table . " 
                     WHERE role = :role AND status = 'active'
                     ORDER BY name";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':role', $role);
            $stmt->execute();
            
            return $stmt->fetchAll();
        } catch (Exception $e) {
            throw new Exception('خطأ في جلب المستخدمين: ' . $e->getMessage());
        }
    }
    
    public function getActiveUsers() {
        try {
            $query = "SELECT id, name, email, role, department, phone, last_login 
                     FROM " . $this->table . " 
                     WHERE status = 'active'
                     ORDER BY name";
            
            $stmt = $this->conn->prepare($query);
            $stmt->execute();
            
            return $stmt->fetchAll();
        } catch (Exception $e) {
            throw new Exception('خطأ في جلب المستخدمين النشطين: ' . $e->getMessage());
        }
    }
    
    public function emailExists($email, $excludeId = null) {
        try {
            if ($excludeId) {
                $query = "SELECT id FROM " . $this->table . " WHERE email = :email AND id != :exclude_id";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(':email', $email);
                $stmt->bindParam(':exclude_id', $excludeId);
            } else {
                $query = "SELECT id FROM " . $this->table . " WHERE email = :email";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(':email', $email);
            }
            
            $stmt->execute();
            return $stmt->rowCount() > 0;
        } catch (Exception $e) {
            return false;
        }
    }
    
    public function updatePassword($userId, $newPassword) {
        try {
            $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT, ['cost' => self::PASSWORD_HASH_COST]);
            
            $query = "UPDATE " . $this->table . " SET password = :password WHERE id = :id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':password', $hashedPassword);
            $stmt->bindParam(':id', $userId);
            
            if ($stmt->execute()) {
                $this->logActivity($userId, 'password_changed', 'تم تغيير كلمة المرور');
                return [
                    'success' => true,
                    'message' => 'تم تغيير كلمة المرور بنجاح'
                ];
            } else {
                return [
                    'success' => false,
                    'message' => 'فشل في تغيير كلمة المرور'
                ];
            }
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'خطأ في قاعدة البيانات: ' . $e->getMessage()
            ];
        }
    }
    
    public function getUserStats() {
        try {
            $query = "SELECT 
                        COUNT(*) as total_users,
                        COUNT(CASE WHEN status = 'active' THEN 1 END) as active_users,
                        COUNT(CASE WHEN role = 'admin' THEN 1 END) as admin_users,
                        COUNT(CASE WHEN role = 'employee' THEN 1 END) as employee_users,
                        COUNT(CASE WHEN last_login >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END) as recent_logins
                      FROM " . $this->table;
            
            $stmt = $this->conn->prepare($query);
            $stmt->execute();
            
            return $stmt->fetch();
        } catch (Exception $e) {
            return [
                'total_users' => 0,
                'active_users' => 0,
                'admin_users' => 0,
                'employee_users' => 0,
                'recent_logins' => 0
            ];
        }
    }
}
?>