
-- إدراج المستخدمين الافتراضيين للاختبار
INSERT INTO users (name, email, password, role, department, phone, status) VALUES
('مدير النظام', 'admin@xferamedia.com', '$2y$12$LQv3c1ydiCwO0cxSNJ.rXOKgRUbCx6JJ0MZGXVsOKfZjzAmOOvA7K', 'super_admin', 'إدارة', '0123456789', 'active'),
('أحمد محمد', 'ahmed@xferamedia.com', '$2y$12$LQv3c1ydiCwO0cxSNJ.rXOKgRUbCx6JJ0MZGXVsOKfZjzAmOOvA7K', 'admin', 'تقنية المعلومات', '0123456790', 'active'),
('فاطمة علي', 'fatima@xferamedia.com', '$2y$12$LQv3c1ydiCwO0cxSNJ.rXOKgRUbCx6JJ0MZGXVsOKfZjzAmOOvA7K', 'employee', 'الموارد البشرية', '0123456791', 'active');

-- كلمة المرور لجميع المستخدمين: 123456789
