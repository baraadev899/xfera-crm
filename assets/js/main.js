
// Mock data for users
const MOCK_USERS = [
    {
        id: 1,
        name: 'أحمد محمد',
        email: 'admin@xferamedia.com',
        password: '123456789',
        role: 'admin',
        avatar: 'assets/images/user-avatar.jpg'
    },
    {
        id: 2,
        name: 'فاطمة أحمد',
        email: 'fatima@xferamedia.com',
        password: '123456789',
        role: 'employee',
        avatar: 'assets/images/user-avatar.jpg'
    },
    {
        id: 3,
        name: 'محمد علي',
        email: 'mohamed@xferamedia.com',
        password: '123456789',
        role: 'manager',
        avatar: 'assets/images/user-avatar.jpg'
    }
];

// Utility functions
function showAlert(message, type = 'info') {
    const alertDiv = document.createElement('div');
    alertDiv.className = `alert alert-${type}`;
    alertDiv.textContent = message;
    
    // Add styles if they don't exist
    if (!document.querySelector('#alert-styles')) {
        const style = document.createElement('style');
        style.id = 'alert-styles';
        style.textContent = `
            .alert {
                position: fixed;
                top: 20px;
                right: 20px;
                padding: 15px 20px;
                border-radius: 5px;
                color: white;
                font-family: 'Cairo', sans-serif;
                z-index: 10000;
                box-shadow: 0 4px 12px rgba(0,0,0,0.15);
                transition: opacity 0.3s ease;
            }
            .alert-success { background-color: #28a745; }
            .alert-error { background-color: #dc3545; }
            .alert-info { background-color: #17a2b8; }
            .alert-warning { background-color: #ffc107; color: #212529; }
        `;
        document.head.appendChild(style);
    }
    
    document.body.appendChild(alertDiv);
    
    setTimeout(() => {
        alertDiv.style.opacity = '0';
        setTimeout(() => {
            if (alertDiv.parentNode) {
                alertDiv.parentNode.removeChild(alertDiv);
            }
        }, 300);
    }, 3000);
}

function formatDate(dateString) {
    if (!dateString) return 'غير محدد';
    
    const date = new Date(dateString);
    return date.toLocaleDateString('ar-SA', {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    });
}

// Mock authentication
function mockLogin(email, password) {
    const user = MOCK_USERS.find(u => u.email === email && u.password === password);
    
    if (user) {
        // Create mock token
        const token = btoa(JSON.stringify({
            user_id: user.id,
            email: user.email,
            role: user.role,
            exp: Date.now() + (24 * 60 * 60 * 1000) // 24 hours
        }));
        
        // Store in localStorage
        localStorage.setItem('auth_token', token);
        localStorage.setItem('user_data', JSON.stringify({
            id: user.id,
            name: user.name,
            email: user.email,
            role: user.role,
            avatar: user.avatar
        }));
        
        return {
            success: true,
            message: 'تم تسجيل الدخول بنجاح',
            token: token,
            user: user
        };
    } else {
        return {
            success: false,
            message: 'البريد الإلكتروني أو كلمة المرور غير صحيحة'
        };
    }
}

function checkAuth() {
    const token = localStorage.getItem('auth_token');
    if (!token) return false;
    
    try {
        const tokenData = JSON.parse(atob(token));
        if (tokenData.exp < Date.now()) {
            localStorage.removeItem('auth_token');
            localStorage.removeItem('user_data');
            return false;
        }
        return true;
    } catch (error) {
        localStorage.removeItem('auth_token');
        localStorage.removeItem('user_data');
        return false;
    }
}

function logout() {
    localStorage.removeItem('auth_token');
    localStorage.removeItem('user_data');
    window.location.href = 'index.html';
}

// Initialize application
document.addEventListener('DOMContentLoaded', function() {
    // Handle login form
    const loginForm = document.getElementById('loginForm');
    if (loginForm) {
        loginForm.addEventListener('submit', handleLogin);
    }
    
    // Handle sidebar toggle
    const sidebarToggle = document.querySelector('.sidebar-toggle');
    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', function() {
            const sidebar = document.querySelector('.sidebar');
            if (sidebar) {
                sidebar.classList.toggle('collapsed');
            }
        });
    }
    
    // Handle user menu
    const userMenu = document.querySelector('.user-menu');
    if (userMenu) {
        userMenu.addEventListener('click', function() {
            const dropdown = document.createElement('div');
            dropdown.className = 'user-dropdown';
            dropdown.innerHTML = `
                <div class="dropdown-item" onclick="logout()">
                    <i class="fas fa-sign-out-alt"></i>
                    تسجيل الخروج
                </div>
            `;
            
            // Add dropdown styles if they don't exist
            if (!document.querySelector('#dropdown-styles')) {
                const style = document.createElement('style');
                style.id = 'dropdown-styles';
                style.textContent = `
                    .user-dropdown {
                        position: absolute;
                        top: 100%;
                        right: 0;
                        background: white;
                        border: 1px solid #ddd;
                        border-radius: 5px;
                        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
                        z-index: 1000;
                        min-width: 150px;
                    }
                    .dropdown-item {
                        padding: 10px 15px;
                        cursor: pointer;
                        transition: background-color 0.2s;
                        display: flex;
                        align-items: center;
                        gap: 8px;
                    }
                    .dropdown-item:hover {
                        background-color: #f8f9fa;
                    }
                    .user-menu {
                        position: relative;
                    }
                `;
                document.head.appendChild(style);
            }
            
            // Remove existing dropdown
            const existingDropdown = document.querySelector('.user-dropdown');
            if (existingDropdown) {
                existingDropdown.remove();
            }
            
            userMenu.appendChild(dropdown);
            
            // Close dropdown when clicking outside
            document.addEventListener('click', function closeDropdown(e) {
                if (!userMenu.contains(e.target)) {
                    dropdown.remove();
                    document.removeEventListener('click', closeDropdown);
                }
            });
        });
    }
    
    // Check if user is on dashboard page and not authenticated
    if (window.location.pathname.includes('dashboard.html') || 
        window.location.pathname.includes('employees.html') ||
        window.location.pathname.includes('projects.html')) {
        if (!checkAuth()) {
            window.location.href = 'index.html';
        }
    }
    
    // If on login page and already authenticated, redirect to dashboard
    if (window.location.pathname.includes('index.html') || window.location.pathname === '/') {
        if (checkAuth()) {
            window.location.href = 'dashboard.html';
        }
    }
});

async function handleLogin(event) {
    event.preventDefault();
    
    const email = document.getElementById('email').value;
    const password = document.getElementById('password').value;
    const submitButton = event.target.querySelector('button[type="submit"]');
    
    // Show loading state
    const originalText = submitButton.innerHTML;
    submitButton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري تسجيل الدخول...';
    submitButton.disabled = true;
    
    try {
        // Simulate API delay
        await new Promise(resolve => setTimeout(resolve, 1000));
        
        const result = mockLogin(email, password);
        
        if (result.success) {
            showAlert(result.message, 'success');
            
            // Redirect to dashboard after short delay
            setTimeout(() => {
                window.location.href = 'dashboard.html';
            }, 1000);
        } else {
            showAlert(result.message, 'error');
        }
    } catch (error) {
        console.error('Login error:', error);
        showAlert('حدث خطأ أثناء تسجيل الدخول', 'error');
    } finally {
        // Reset button state
        submitButton.innerHTML = originalText;
        submitButton.disabled = false;
    }
}

// Make functions available globally
window.logout = logout;
window.showAlert = showAlert;
window.formatDate = formatDate;
window.checkAuth = checkAuth;
