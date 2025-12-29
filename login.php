<?php
require_once 'config.php';

// Redirect if user is already logged in
if (isLoggedIn()) {
    redirect('index.php');
}

$errors = [];
$success = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Get and clean input data with enhanced security
    $email = filter_var(trim($_POST['email'] ?? ''), FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'] ?? '';
    $rememberMe = isset($_POST['rememberMe']);
    
    // Enhanced validation
    if (empty($email)) {
        $errors[] = 'Email wajib diisi';
    } elseif (!validateEmail($email)) {
        $errors[] = 'Format email tidak valid';
    } elseif (strlen($email) > 100) {
        $errors[] = 'Email maksimal 100 karakter';
    }
    
    if (empty($password)) {
        $errors[] = 'Password wajib diisi';
    } elseif (strlen($password) < 1) {
        $errors[] = 'Password tidak boleh kosong';
    }
    
    // Rate limiting check (prevent brute force)
    $ip = $_SERVER['REMOTE_ADDR'];
    $currentTime = date('Y-m-d H:i:s');
    $timeThreshold = date('Y-m-d H:i:s', strtotime('-15 minutes'));
    
    try {
        $database = new Database();
        $conn = $database->getConnection();
        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM login_attempts WHERE ip_address = ? AND attempt_time > ?");
        $stmt->execute([$ip, $timeThreshold]);
        $attemptCount = $stmt->fetch()['count'];
        
        if ($attemptCount >= 5) {
            $errors[] = 'Terlalu banyak percobaan login. Silakan coba lagi dalam 15 menit.';
        }
    } catch (PDOException $e) {
        // If table doesn't exist, continue (this is optional security)
    }
    
    // If no errors, proceed with login
    if (empty($errors)) {
        try {
            $user = new User();
            $userData = $user->login($email, $password);
            
            if ($userData) {
                // Set session variables
                $_SESSION['user_id'] = $userData['id'];
                $_SESSION['user_name'] = $userData['name'];
                $_SESSION['user_email'] = $userData['email'];
                $_SESSION['login_time'] = time();
                
                // Set remember me cookie if checked
                if ($rememberMe) {
                    $token = bin2hex(random_bytes(32));
                    $expiry = time() + (30 * 24 * 60 * 60); // 30 days
                    
                    setcookie('remember_token', $token, $expiry, '/', '', false, true);
                    
                    // Store token in database (optional enhanced security)
                    try {
                        $database = new Database();
                        $conn = $database->getConnection();
                        $stmt = $conn->prepare("INSERT INTO remember_tokens (user_id, token, expiry) VALUES (?, ?, ?)");
                        $stmt->execute([$userData['id'], $token, date('Y-m-d H:i:s', $expiry)]);
                    } catch (PDOException $e) {
                        // Ignore if table doesn't exist
                    }
                }
                
                // Log successful login
                error_log("Login successful for email: " . $email . " from IP: " . $ip);
                
                // Redirect to intended page or index
                $redirectPage = $_SESSION['redirect_after_login'] ?? 'index.php';
                unset($_SESSION['redirect_after_login']);
                
                header('Location: ' . $redirectPage);
                exit;
                
            } else {
                $errors[] = 'Email atau password salah';
                
                // Log failed login attempt
                error_log("Login failed for email: " . $email . " from IP: " . $ip);
                
                // Log failed attempt for rate limiting
                try {
                    $database = new Database();
                    $conn = $database->getConnection();
                    $stmt = $conn->prepare("INSERT INTO login_attempts (ip_address, attempt_time, email) VALUES (?, ?, ?)");
                    $stmt->execute([$ip, $currentTime, $email]);
                } catch (PDOException $e) {
                    // Ignore if table doesn't exist
                }
            }
        } catch (PDOException $e) {
            $errors[] = 'Terjadi kesalahan. Silakan coba lagi.';
            error_log("Login error: " . $e->getMessage());
        }
    }
}

// Check for remember me token
if (!isLoggedIn() && isset($_COOKIE['remember_token'])) {
    try {
        $database = new Database();
        $conn = $database->getConnection();
        $token = $_COOKIE['remember_token'];
        
        $stmt = $conn->prepare("SELECT user_id FROM remember_tokens WHERE token = ? AND expiry > NOW()");
        $stmt->execute([$token]);
        $result = $stmt->fetch();
        
        if ($result) {
            $user = new User();
            $userData = $user->getById($result['user_id']);
            
            if ($userData) {
                // Set session variables
                $_SESSION['user_id'] = $userData['id'];
                $_SESSION['user_name'] = $userData['name'];
                $_SESSION['user_email'] = $userData['email'];
                $_SESSION['login_time'] = time();
                
                // Log auto login
                error_log("Auto login successful for user ID: " . $userData['id']);
                
                // Redirect to index
                redirect('index.php');
            }
        }
    } catch (PDOException $e) {
        // Ignore errors in remember me functionality
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - pasar.in</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        :root {
            --primary-color: #002f34;
            --secondary-color: #00d4aa;
            --accent-color: #ff6600;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, var(--primary-color), #004a52);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .navbar-brand {
            font-weight: bold;
            color: var(--primary-color) !important;
        }
        
        .login-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.1);
            overflow: hidden;
            max-width: 900px;
            width: 100%;
            margin: 20px;
        }
        
        .login-left {
            background: linear-gradient(135deg, var(--primary-color), #004a52);
            color: white;
            padding: 60px 40px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            text-align: center;
        }
        
        .login-right {
            padding: 60px 40px;
        }
        
        .brand-logo {
            font-size: 2.5rem;
            font-weight: bold;
            margin-bottom: 20px;
        }
        
        .form-control {
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            padding: 12px 15px;
            font-size: 1rem;
        }
        
        .form-control:focus {
            border-color: var(--secondary-color);
            box-shadow: 0 0 0 0.2rem rgba(0, 212, 170, 0.25);
        }
        
        .btn-login {
            background-color: var(--secondary-color);
            color: var(--primary-color);
            border: none;
            border-radius: 8px;
            padding: 12px 20px;
            font-weight: 600;
            width: 100%;
            transition: all 0.3s ease;
        }
        
        .btn-login:hover {
            background-color: #00b894;
            color: var(--primary-color);
            transform: translateY(-2px);
        }
        
        .social-login {
            border-top: 1px solid #e0e0e0;
            margin-top: 30px;
            padding-top: 30px;
        }
        
        .social-btn {
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            padding: 10px;
            margin-bottom: 10px;
            background: white;
            transition: all 0.3s ease;
        }
        
        .social-btn:hover {
            background-color: #f8f9fa;
            transform: translateY(-2px);
        }
        
        .input-group-text {
            background-color: transparent;
            border: 1px solid #e0e0e0;
            border-right: none;
        }
        
        .form-control.with-icon {
            border-left: none;
        }
        
        .feature-item {
            margin-bottom: 20px;
        }
        
        .feature-icon {
            font-size: 2rem;
            color: var(--secondary-color);
            margin-bottom: 10px;
        }
        
        .alert {
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        @media (max-width: 768px) {
            .login-left {
                display: none;
            }
            
            .login-right {
                padding: 40px 30px;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm fixed-top">
        <div class="container">
            <a class="navbar-brand" href="index.php">
                <i class="bi bi-shop"></i> pasar.in
            </a>
            <div class="d-flex">
                <a href="index.php" class="btn btn-outline-primary me-2">Kembali</a>
            </div>
        </div>
    </nav>

    <!-- Login Container -->
    <div class="login-container mt-5">
        <div class="row g-0">
            <!-- Left Side -->
            <div class="col-lg-5">
                <div class="login-left">
                    <div class="brand-logo">
                        <i class="bi bi-shop"></i> pasar.in
                    </div>
                    <h3 class="mb-4">Selamat Datang Kembali!</h3>
                    <p class="mb-4">Masuk ke akun Anda untuk melanjutkan berbelanja dan berjualan</p>
                    
                    <div class="feature-item">
                        <div class="feature-icon">
                            <i class="bi bi-shield-check"></i>
                        </div>
                        <h6>Transaksi Aman</h6>
                        <small>Perlindungan pembayaran dan pengiriman</small>
                    </div>
                    
                    <div class="feature-item">
                        <div class="feature-icon">
                            <i class="bi bi-chat-dots"></i>
                        </div>
                        <h6>Chat Langsung</h6>
                        <small>Komunikasi langsung dengan penjual</small>
                    </div>
                    
                    <div class="feature-item">
                        <div class="feature-icon">
                            <i class="bi bi-star"></i>
                        </div>
                        <h6>Rating Terpercaya</h6>
                        <small>Sistem rating untuk kepercayaan</small>
                    </div>
                </div>
            </div>
            
            <!-- Right Side -->
            <div class="col-lg-7">
                <div class="login-right">
                    <h3 class="mb-4">Masuk ke Akun Anda</h3>
                    
                    <form method="POST" action="">
                        <?php if (!empty($errors)): ?>
                            <div class="alert alert-danger">
                                <ul class="mb-0">
                                    <?php foreach ($errors as $error): ?>
                                        <li><?php echo htmlspecialchars($error); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                        
                        <div class="mb-3">
                            <label for="email" class="form-label">Email</label>
                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="bi bi-envelope"></i>
                                </span>
                                <input type="email" class="form-control with-icon" id="email" name="email" 
                                       placeholder="Masukkan email Anda" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label for="password" class="form-label">Password</label>
                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="bi bi-lock"></i>
                                </span>
                                <input type="password" class="form-control with-icon" id="password" name="password" 
                                       placeholder="Masukkan password Anda" required>
                                <button class="btn btn-outline-secondary" type="button" id="togglePassword">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>
                        
                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="rememberMe" name="rememberMe" 
                                       <?php echo isset($_POST['rememberMe']) ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="rememberMe">
                                    Ingat saya
                                </label>
                            </div>
                            <a href="#" class="text-decoration-none">Lupa password?</a>
                        </div>
                        
                        <button type="submit" class="btn btn-login mb-3">
                            <i class="bi bi-box-arrow-in-right"></i> Masuk
                        </button>
                    </form>
                    
                    <div class="social-login">
                        <p class="text-center mb-3">Atau masuk dengan</p>
                        
                        <button class="btn social-btn w-100 mb-2">
                            <i class="bi bi-google text-danger"></i> Google
                        </button>
                        
                        <button class="btn social-btn w-100 mb-2">
                            <i class="bi bi-facebook text-primary"></i> Facebook
                        </button>
                    </div>
                    
                    <div class="text-center mt-4">
                        <p>Belum punya akun? <a href="register.php" class="text-decoration-none">Daftar sekarang</a></p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Toggle password visibility
            const togglePassword = document.getElementById('togglePassword');
            const passwordInput = document.getElementById('password');
            
            togglePassword.addEventListener('click', function() {
                const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                passwordInput.setAttribute('type', type);
                
                // Change icon
                const icon = this.querySelector('i');
                icon.classList.toggle('bi-eye');
                icon.classList.toggle('bi-eye-slash');
            });
            
            // Form submission
            const loginForm = document.querySelector('form');
            loginForm.addEventListener('submit', function(e) {
                const email = document.getElementById('email').value;
                const password = document.getElementById('password').value;
                
                // Client-side validation
                if (!email || !password) {
                    e.preventDefault();
                    alert('Mohon isi semua field');
                    return false;
                }
                
                // Basic email format check
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!emailRegex.test(email)) {
                    e.preventDefault();
                    alert('Format email tidak valid');
                    return false;
                }
                
                // Allow form to submit to server
                return true;
            });
        });
    </script>
</body>
</html>
