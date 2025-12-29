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
    $firstName = cleanInput($_POST['firstName'] ?? '');
    $lastName = cleanInput($_POST['lastName'] ?? '');
    $email = filter_var(trim($_POST['email'] ?? ''), FILTER_SANITIZE_EMAIL);
    $whatsapp = preg_replace('/[^0-9+\-\s]/', '', trim($_POST['whatsapp'] ?? ''));
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirmPassword'] ?? '';
    $agreeTerms = isset($_POST['agreeTerms']);
    
    // Enhanced validation
    if (empty($firstName)) {
        $errors[] = 'Nama depan wajib diisi';
    } elseif (!preg_match('/^[a-zA-Z\s\-\.]+$/', $firstName)) {
        $errors[] = 'Nama depan hanya boleh mengandung huruf, spasi, titik, dan strip';
    } elseif (strlen($firstName) < 2 || strlen($firstName) > 50) {
        $errors[] = 'Nama depan harus 2-50 karakter';
    }
    
    if (empty($lastName)) {
        $errors[] = 'Nama belakang wajib diisi';
    } elseif (!preg_match('/^[a-zA-Z\s\-\.]+$/', $lastName)) {
        $errors[] = 'Nama belakang hanya boleh mengandung huruf, spasi, titik, dan strip';
    } elseif (strlen($lastName) < 2 || strlen($lastName) > 50) {
        $errors[] = 'Nama belakang harus 2-50 karakter';
    }
    
    if (empty($email)) {
        $errors[] = 'Email wajib diisi';
    } elseif (!validateEmail($email)) {
        $errors[] = 'Format email tidak valid';
    } elseif (strlen($email) > 100) {
        $errors[] = 'Email maksimal 100 karakter';
    }
    
    if (empty($whatsapp)) {
        $errors[] = 'Nomor WhatsApp wajib diisi';
    } elseif (!preg_match('/^[0-9+\-\s]+$/', $whatsapp)) {
        $errors[] = 'Format nomor WhatsApp tidak valid';
    } elseif (strlen($whatsapp) < 10 || strlen($whatsapp) > 15) {
        $errors[] = 'Nomor WhatsApp harus 10-15 digit';
    }
    
    if (empty($password)) {
        $errors[] = 'Password wajib diisi';
    } elseif (strlen($password) < 8) {
        $errors[] = 'Password minimal 8 karakter';
    } elseif (strlen($password) > 128) {
        $errors[] = 'Password maksimal 128 karakter';
    } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).+$/', $password)) {
        $errors[] = 'Password harus mengandung huruf besar, huruf kecil, dan angka';
    }
    
    if (empty($confirmPassword)) {
        $errors[] = 'Konfirmasi password wajib diisi';
    } elseif ($password !== $confirmPassword) {
        $errors[] = 'Password tidak cocok';
    }
    
    if (!$agreeTerms) {
        $errors[] = 'Anda harus menyetujui syarat dan ketentuan';
    }
    
    // Rate limiting check (prevent brute force)
    $ip = $_SERVER['REMOTE_ADDR'];
    $currentTime = date('Y-m-d H:i:s');
    $timeThreshold = date('Y-m-d H:i:s', strtotime('-5 minutes'));
    
    try {
        $database = new Database();
        $conn = $database->getConnection();
        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM registration_attempts WHERE ip_address = ? AND attempt_time > ?");
        $stmt->execute([$ip, $timeThreshold]);
        $attemptCount = $stmt->fetch()['count'];
        
        if ($attemptCount >= 5) {
            $errors[] = 'Terlalu banyak percobaan. Silakan coba lagi dalam 5 menit.';
        }
    } catch (PDOException $e) {
        // If table doesn't exist, continue (this is optional security)
    }
    
    // If no errors, proceed with registration
    if (empty($errors)) {
        try {
            $database = new Database();
            $conn = $database->getConnection();
            
            // Check if email already exists
            $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                $errors[] = 'Email sudah terdaftar. Silakan gunakan email lain.';
            }
            
            // Check if WhatsApp already exists
            $stmt = $conn->prepare("SELECT id FROM users WHERE whatsapp = ?");
            $stmt->execute([$whatsapp]);
            if ($stmt->fetch()) {
                $errors[] = 'Nomor WhatsApp sudah terdaftar. Silakan gunakan nomor lain.';
            }
            
            // If no duplicates, proceed with registration
            if (empty($errors)) {
                // Enhanced password hashing with higher cost
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT, ['cost' => 12]);
                $fullName = $firstName . ' ' . $lastName;
                
                // Insert user with WhatsApp
                $stmt = $conn->prepare("INSERT INTO users (name, email, whatsapp, password) VALUES (?, ?, ?, ?)");
                $result = $stmt->execute([$fullName, $email, $whatsapp, $hashedPassword]);
                
                if ($result) {
                    // Log successful registration
                    error_log("Registration successful for email: " . $email);
                    
                    $success = 'Registrasi berhasil! Silakan login untuk melanjutkan.';
                    // Redirect to login after 2 seconds
                    header('refresh:2;url=login.php');
                    
                    // Clear registration attempts for this IP
                    try {
                        $database = new Database();
                        $conn = $database->getConnection();
                        $stmt = $conn->prepare("DELETE FROM registration_attempts WHERE ip_address = ?");
                        $stmt->execute([$ip]);
                    } catch (PDOException $e) {
                        // Ignore if table doesn't exist
                    }
                } else {
                    $errors[] = 'Terjadi kesalahan. Silakan coba lagi.';
                }
            }
        } catch (PDOException $e) {
            $errors[] = 'Terjadi kesalahan. Silakan coba lagi.';
            error_log("Registration error: " . $e->getMessage());
            
            // Log failed attempt for rate limiting
            try {
                $database = new Database();
                $conn = $database->getConnection();
                $stmt = $conn->prepare("INSERT INTO registration_attempts (ip_address, attempt_time) VALUES (?, ?)");
                $stmt->execute([$ip, $currentTime]);
            } catch (PDOException $e) {
                // Ignore if table doesn't exist
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar - pasar.in</title>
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
        
        .register-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.1);
            overflow: hidden;
            max-width: 900px;
            width: 100%;
            margin: 20px;
        }
        
        .register-left {
            background: linear-gradient(135deg, var(--primary-color), #004a52);
            color: white;
            padding: 60px 40px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            text-align: center;
        }
        
        .register-right {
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
        
        .btn-register {
            background-color: var(--secondary-color);
            color: var(--primary-color);
            border: none;
            border-radius: 8px;
            padding: 12px 20px;
            font-weight: 600;
            width: 100%;
            transition: all 0.3s ease;
        }
        
        .btn-register:hover {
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
        
        .password-strength {
            height: 5px;
            border-radius: 3px;
            margin-top: 5px;
            background-color: #e0e0e0;
            overflow: hidden;
        }
        
        .password-strength-bar {
            height: 100%;
            width: 0;
            transition: width 0.3s ease;
        }
        
        .strength-weak { background-color: #dc3545; }
        .strength-medium { background-color: #ffc107; }
        .strength-strong { background-color: #28a745; }
        
        .alert {
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        @media (max-width: 768px) {
            .register-left {
                display: none;
            }
            
            .register-right {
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

    <!-- Register Container -->
    <div class="register-container mt-5">
        <div class="row g-0">
            <!-- Left Side -->
            <div class="col-lg-5">
                <div class="register-left">
                    <div class="brand-logo">
                        <i class="bi bi-shop"></i> pasar.in
                    </div>
                    <h3 class="mb-4">Bergabung dengan Kami!</h3>
                    <p class="mb-4">Daftar sekarang dan mulai jual beli dengan mudah dan aman</p>
                    
                    <div class="feature-item">
                        <div class="feature-icon">
                            <i class="bi bi-person-plus"></i>
                        </div>
                        <h6>Gratis Daftar</h6>
                        <small>Tanpa biaya pendaftaran</small>
                    </div>
                    
                    <div class="feature-item">
                        <div class="feature-icon">
                            <i class="bi bi-lightning"></i>
                        </div>
                        <h6>Mudah & Cepat</h6>
                        <small>Daftar dalam hitungan menit</small>
                    </div>
                    
                    <div class="feature-item">
                        <div class="feature-icon">
                            <i class="bi bi-gift"></i>
                        </div>
                        <h6>Penawaran Spesial</h6>
                        <small>Dapatkan promo eksklusif</small>
                    </div>
                </div>
            </div>
            
            <!-- Right Side -->
            <div class="col-lg-7">
                <div class="register-right">
                    <h3 class="mb-4">Buat Akun Baru</h3>
                    
                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger">
                            <ul class="mb-0">
                                <?php foreach ($errors as $error): ?>
                                    <li><?php echo htmlspecialchars($error); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($success)): ?>
                        <div class="alert alert-success">
                            <?php echo htmlspecialchars($success); ?>
                        </div>
                    <?php endif; ?>
                    
                    <form method="POST" action="">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="firstName" class="form-label">Nama Depan</label>
                                <div class="input-group">
                                    <span class="input-group-text">
                                        <i class="bi bi-person"></i>
                                    </span>
                                    <input type="text" class="form-control with-icon" id="firstName" name="firstName" 
                                           placeholder="Nama depan" value="<?php echo htmlspecialchars($_POST['firstName'] ?? ''); ?>" required>
                                </div>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label for="lastName" class="form-label">Nama Belakang</label>
                                <div class="input-group">
                                    <span class="input-group-text">
                                        <i class="bi bi-person"></i>
                                    </span>
                                    <input type="text" class="form-control with-icon" id="lastName" name="lastName" 
                                           placeholder="Nama belakang" value="<?php echo htmlspecialchars($_POST['lastName'] ?? ''); ?>" required>
                                </div>
                            </div>
                        </div>
                        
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
                            <label for="whatsapp" class="form-label">Nomor WhatsApp <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="bi bi-whatsapp"></i>
                                </span>
                                <input type="tel" class="form-control with-icon" id="whatsapp" name="whatsapp" 
                                       placeholder="08xx-xxxx-xxxx" value="<?php echo htmlspecialchars($_POST['whatsapp'] ?? ''); ?>" required>
                            </div>
                            <small class="text-muted">Nomor WhatsApp untuk verifikasi dan komunikasi</small>
                        </div>
                        
                        <div class="mb-3">
                            <label for="password" class="form-label">Password</label>
                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="bi bi-lock"></i>
                                </span>
                                <input type="password" class="form-control with-icon" id="password" name="password" 
                                       placeholder="Minimal 8 karakter" required>
                                <button class="btn btn-outline-secondary" type="button" id="togglePassword">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                            <div class="password-strength">
                                <div class="password-strength-bar" id="passwordStrength"></div>
                            </div>
                            <small class="text-muted">Gunakan kombinasi huruf, angka, dan simbol</small>
                        </div>
                        
                        <div class="mb-3">
                            <label for="confirmPassword" class="form-label">Konfirmasi Password</label>
                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="bi bi-lock-fill"></i>
                                </span>
                                <input type="password" class="form-control with-icon" id="confirmPassword" name="confirmPassword" 
                                       placeholder="Masukkan kembali password" required>
                                <button class="btn btn-outline-secondary" type="button" id="toggleConfirmPassword">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>
                        
                        <div class="mb-4">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="agreeTerms" name="agreeTerms" 
                                       <?php echo isset($_POST['agreeTerms']) ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="agreeTerms">
                                    Saya setuju dengan <a href="#" class="text-decoration-none">Syarat & Ketentuan</a> dan <a href="#" class="text-decoration-none">Kebijakan Privasi</a>
                                </label>
                            </div>
                        </div>
                        
                        <button type="submit" class="btn btn-register mb-3">
                            <i class="bi bi-person-plus"></i> Daftar Sekarang
                        </button>
                    </form>
                    
                    <div class="social-login">
                        <p class="text-center mb-3">Atau daftar dengan</p>
                        
                        <button class="btn social-btn w-100 mb-2">
                            <i class="bi bi-google text-danger"></i> Google
                        </button>
                        
                        <button class="btn social-btn w-100 mb-2">
                            <i class="bi bi-facebook text-primary"></i> Facebook
                        </button>
                    </div>
                    
                    <div class="text-center mt-4">
                        <p>Sudah punya akun? <a href="login.php" class="text-decoration-none">Masuk di sini</a></p>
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
            const toggleConfirmPassword = document.getElementById('toggleConfirmPassword');
            const confirmPasswordInput = document.getElementById('confirmPassword');
            
            togglePassword.addEventListener('click', function() {
                const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                passwordInput.setAttribute('type', type);
                
                const icon = this.querySelector('i');
                icon.classList.toggle('bi-eye');
                icon.classList.toggle('bi-eye-slash');
            });
            
            toggleConfirmPassword.addEventListener('click', function() {
                const type = confirmPasswordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                confirmPasswordInput.setAttribute('type', type);
                
                const icon = this.querySelector('i');
                icon.classList.toggle('bi-eye');
                icon.classList.toggle('bi-eye-slash');
            });
            
            // Password strength checker
            passwordInput.addEventListener('input', function() {
                const password = this.value;
                const strengthBar = document.getElementById('passwordStrength');
                
                let strength = 0;
                
                if (password.length >= 8) strength++;
                if (password.match(/[a-z]/)) strength++;
                if (password.match(/[A-Z]/)) strength++;
                if (password.match(/[0-9]/)) strength++;
                if (password.match(/[^a-zA-Z0-9]/)) strength++;
                
                strengthBar.className = 'password-strength-bar';
                
                if (strength <= 2) {
                    strengthBar.style.width = '33%';
                    strengthBar.classList.add('strength-weak');
                } else if (strength <= 4) {
                    strengthBar.style.width = '66%';
                    strengthBar.classList.add('strength-medium');
                } else {
                    strengthBar.style.width = '100%';
                    strengthBar.classList.add('strength-strong');
                }
            });
            
            // Form validation on client side (additional validation)
            const registerForm = document.querySelector('form');
            registerForm.addEventListener('submit', function(e) {
                const firstName = document.getElementById('firstName').value.trim();
                const lastName = document.getElementById('lastName').value.trim();
                const email = document.getElementById('email').value.trim();
                const whatsapp = document.getElementById('whatsapp').value.trim();
                const password = document.getElementById('password').value;
                const confirmPassword = document.getElementById('confirmPassword').value;
                const agreeTerms = document.getElementById('agreeTerms').checked;
                
                // Name validation
                if (firstName.length < 2 || firstName.length > 50) {
                    e.preventDefault();
                    alert('Nama depan harus 2-50 karakter');
                    return false;
                }
                
                if (lastName.length < 2 || lastName.length > 50) {
                    e.preventDefault();
                    alert('Nama belakang harus 2-50 karakter');
                    return false;
                }
                
                // Email validation
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!emailRegex.test(email)) {
                    e.preventDefault();
                    alert('Format email tidak valid');
                    return false;
                }
                
                // WhatsApp validation
                const phoneRegex = /^[0-9+\-\s]+$/;
                if (!phoneRegex.test(whatsapp) || whatsapp.length < 10 || whatsapp.length > 15) {
                    e.preventDefault();
                    alert('Nomor WhatsApp tidak valid (10-15 digit)');
                    return false;
                }
                
                // Password validation
                if (password.length < 8) {
                    e.preventDefault();
                    alert('Password minimal 8 karakter');
                    return false;
                }
                
                if (!password.match(/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).+$/)) {
                    e.preventDefault();
                    alert('Password harus mengandung huruf besar, huruf kecil, dan angka');
                    return false;
                }
                
                // Client-side password confirmation check
                if (password !== confirmPassword) {
                    e.preventDefault();
                    alert('Password tidak cocok');
                    return false;
                }
                
                // Terms agreement check
                if (!agreeTerms) {
                    e.preventDefault();
                    alert('Anda harus menyetujui syarat dan ketentuan');
                    return false;
                }
                
                // Allow form to submit to server
                return true;
            });
        });
    </script>
</body>
</html>
