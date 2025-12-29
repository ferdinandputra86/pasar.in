<?php
require_once 'config.php';

// Redirect if user is not logged in
if (!isLoggedIn()) {
    redirect('login.php');
}

// Get current user ID
$user_id = $_SESSION['user_id'];

// Get user information
$user_info = null;
try {
    $database = new Database();
    $conn = $database->getConnection();
    $stmt = $conn->prepare("SELECT name, email, whatsapp, created_at FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user_info = $stmt->fetch();
} catch (Exception $e) {
    error_log("Error getting user info: " . $e->getMessage());
}

$errors = [];
$success = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Get and clean input data
    $name = cleanInput($_POST['name'] ?? '');
    $email = filter_var(trim($_POST['email'] ?? ''), FILTER_SANITIZE_EMAIL);
    $whatsapp = preg_replace('/[^0-9+\-\s]/', '', trim($_POST['whatsapp'] ?? ''));
    $currentPassword = $_POST['currentPassword'] ?? '';
    $newPassword = $_POST['newPassword'] ?? '';
    $confirmPassword = $_POST['confirmPassword'] ?? '';
    
    // Validation
    if (empty($name)) {
        $errors[] = 'Nama wajib diisi';
    } elseif (!preg_match('/^[a-zA-Z\s\-\.]+$/', $name)) {
        $errors[] = 'Nama hanya boleh mengandung huruf, spasi, titik, dan strip';
    } elseif (strlen($name) < 2 || strlen($name) > 100) {
        $errors[] = 'Nama harus 2-100 karakter';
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
    
    // Password validation (only if user wants to change password)
    if (!empty($currentPassword) || !empty($newPassword) || !empty($confirmPassword)) {
        if (empty($currentPassword)) {
            $errors[] = 'Password saat ini wajib diisi untuk mengubah password';
        }
        
        if (empty($newPassword)) {
            $errors[] = 'Password baru wajib diisi';
        } elseif (strlen($newPassword) < 8) {
            $errors[] = 'Password baru minimal 8 karakter';
        } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).+$/', $newPassword)) {
            $errors[] = 'Password baru harus mengandung huruf besar, huruf kecil, dan angka';
        }
        
        if (empty($confirmPassword)) {
            $errors[] = 'Konfirmasi password baru wajib diisi';
        } elseif ($newPassword !== $confirmPassword) {
            $errors[] = 'Password baru tidak cocok';
        }
    }
    
    // If no errors, proceed with update
    if (empty($errors)) {
        try {
            $database = new Database();
            $conn = $database->getConnection();
            
            // Verify current password if user wants to change password
            if (!empty($currentPassword)) {
                $stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
                $stmt->execute([$user_id]);
                $user = $stmt->fetch();
                
                if (!password_verify($currentPassword, $user['password'])) {
                    $errors[] = 'Password saat ini salah';
                }
            }
            
            // Check if email already exists (excluding current user)
            $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $stmt->execute([$email, $user_id]);
            if ($stmt->fetch()) {
                $errors[] = 'Email sudah terdaftar. Silakan gunakan email lain.';
            }
            
            // Check if WhatsApp already exists (excluding current user)
            $stmt = $conn->prepare("SELECT id FROM users WHERE whatsapp = ? AND id != ?");
            $stmt->execute([$whatsapp, $user_id]);
            if ($stmt->fetch()) {
                $errors[] = 'Nomor WhatsApp sudah terdaftar. Silakan gunakan nomor lain.';
            }
            
            // If no duplicates, proceed with update
            if (empty($errors)) {
                // Update session name if name changed
                if ($name !== $_SESSION['user_name']) {
                    $_SESSION['user_name'] = $name;
                }
                
                // Prepare update query
                if (!empty($newPassword)) {
                    // Update with new password
                    $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT, ['cost' => 12]);
                    $stmt = $conn->prepare("UPDATE users SET name = ?, email = ?, whatsapp = ?, password = ? WHERE id = ?");
                    $result = $stmt->execute([$name, $email, $whatsapp, $hashedPassword, $user_id]);
                } else {
                    // Update without password change
                    $stmt = $conn->prepare("UPDATE users SET name = ?, email = ?, whatsapp = ? WHERE id = ?");
                    $result = $stmt->execute([$name, $email, $whatsapp, $user_id]);
                }
                
                if ($result) {
                    // Refresh user info
                    $stmt = $conn->prepare("SELECT name, email, whatsapp, created_at FROM users WHERE id = ?");
                    $stmt->execute([$user_id]);
                    $user_info = $stmt->fetch();
                    
                    $success = 'Profil berhasil diperbarui!';
                } else {
                    $errors[] = 'Terjadi kesalahan. Silakan coba lagi.';
                }
            }
        } catch (PDOException $e) {
            $errors[] = 'Terjadi kesalahan. Silakan coba lagi.';
            error_log("Profile update error: " . $e->getMessage());
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Profil - pasar.in</title>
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
            background-color: #f8f9fa;
        }
        
        .navbar-brand {
            font-weight: bold;
            color: var(--primary-color) !important;
        }
        
        .profile-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            padding: 40px;
            margin-top: 30px;
        }
        
        .profile-header {
            text-align: center;
            margin-bottom: 40px;
        }
        
        .profile-avatar {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary-color), #003d42);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 3rem;
            margin: 0 auto 20px;
        }
        
        .form-label {
            font-weight: 600;
            color: var(--primary-color);
            margin-bottom: 8px;
        }
        
        .form-control {
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            padding: 12px 15px;
            transition: all 0.3s ease;
        }
        
        .form-control:focus {
            border-color: var(--secondary-color);
            box-shadow: 0 0 0 0.2rem rgba(0, 212, 170, 0.25);
        }
        
        .input-group-text {
            background: var(--primary-color);
            color: white;
            border: none;
            border-radius: 8px 0 0 8px;
        }
        
        .btn-primary {
            background: var(--primary-color);
            border: none;
            border-radius: 8px;
            padding: 12px 30px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-primary:hover {
            background: #003d42;
            transform: translateY(-2px);
        }
        
        .btn-outline-primary {
            color: var(--primary-color);
            border: 2px solid var(--primary-color);
            border-radius: 8px;
            padding: 12px 30px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-outline-primary:hover {
            background: var(--primary-color);
            color: white;
        }
        
        .alert {
            border-radius: 8px;
            border: none;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
        }
        
        .alert-danger {
            background: #f8d7da;
            color: #721c24;
        }
        
        .password-section {
            border-top: 2px solid #e0e0e0;
            padding-top: 30px;
            margin-top: 30px;
        }
        
        .password-toggle {
            cursor: pointer;
            color: #666;
            transition: color 0.3s ease;
        }
        
        .password-toggle:hover {
            color: var(--primary-color);
        }
        
        .info-text {
            font-size: 0.9rem;
            color: #666;
            margin-top: 5px;
        }
        
        .member-since {
            text-align: center;
            color: #666;
            margin-bottom: 30px;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm">
        <div class="container">
            <a class="navbar-brand" href="index.php">
                <i class="bi bi-shop"></i> pasar.in
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="index.php"><i class="bi bi-house"></i> Beranda</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="my-ads.php"><i class="bi bi-list-ul"></i> Iklan Saya</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="post-ads.php"><i class="bi bi-plus-circle"></i> Pasang Iklan</a>
                    </li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="bi bi-person-circle"></i> <?php echo htmlspecialchars($_SESSION['user_name']); ?>
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="my-ads.php"><i class="bi bi-shop"></i> Lapakku</a></li>
                            <li><a class="dropdown-item" href="edit-profile.php"><i class="bi bi-person"></i> Edit Profil</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="logout.php"><i class="bi bi-box-arrow-right"></i> Keluar</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-6">
                <div class="profile-card">
                    <div class="profile-header">
                        <div class="profile-avatar">
                            <i class="bi bi-person"></i>
                        </div>
                        <h2>Edit Profil</h2>
                        <div class="member-since">
                            <small>Bergabung sejak <?php echo date('F Y', strtotime($user_info['created_at'] ?? '')); ?></small>
                        </div>
                    </div>
                    
                    <?php if (!empty($success)): ?>
                        <div class="alert alert-success">
                            <i class="bi bi-check-circle"></i> <?php echo htmlspecialchars($success); ?>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger">
                            <i class="bi bi-exclamation-triangle"></i>
                            <ul class="mb-0">
                                <?php foreach ($errors as $error): ?>
                                    <li><?php echo htmlspecialchars($error); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                    
                    <form method="POST" action="">
                        <!-- Basic Information -->
                        <div class="mb-4">
                            <label for="name" class="form-label">Nama Lengkap</label>
                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="bi bi-person"></i>
                                </span>
                                <input type="text" class="form-control" id="name" name="name" 
                                       value="<?php echo htmlspecialchars($_POST['name'] ?? $user_info['name'] ?? ''); ?>" required>
                            </div>
                            <small class="info-text">Nama yang akan ditampilkan di profil Anda</small>
                        </div>
                        
                        <div class="mb-4">
                            <label for="email" class="form-label">Email</label>
                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="bi bi-envelope"></i>
                                </span>
                                <input type="email" class="form-control" id="email" name="email" 
                                       value="<?php echo htmlspecialchars($_POST['email'] ?? $user_info['email'] ?? ''); ?>" required>
                            </div>
                            <small class="info-text">Email untuk login dan notifikasi</small>
                        </div>
                        
                        <div class="mb-4">
                            <label for="whatsapp" class="form-label">Nomor WhatsApp</label>
                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="bi bi-whatsapp"></i>
                                </span>
                                <input type="tel" class="form-control" id="whatsapp" name="whatsapp" 
                                       value="<?php echo htmlspecialchars($_POST['whatsapp'] ?? $user_info['whatsapp'] ?? ''); ?>" required>
                            </div>
                            <small class="info-text">Nomor WhatsApp untuk komunikasi dengan pembeli</small>
                        </div>
                        
                        <!-- Password Section -->
                        <div class="password-section">
                            <h4 class="mb-4">Ubah Password</h4>
                            <p class="text-muted mb-4">Biarkan kosong jika tidak ingin mengubah password</p>
                            
                            <div class="mb-3">
                                <label for="currentPassword" class="form-label">Password Saat Ini</label>
                                <div class="input-group">
                                    <span class="input-group-text">
                                        <i class="bi bi-lock"></i>
                                    </span>
                                    <input type="password" class="form-control" id="currentPassword" name="currentPassword">
                                    <span class="input-group-text password-toggle" onclick="togglePassword('currentPassword')">
                                        <i class="bi bi-eye"></i>
                                    </span>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label for="newPassword" class="form-label">Password Baru</label>
                                <div class="input-group">
                                    <span class="input-group-text">
                                        <i class="bi bi-lock-fill"></i>
                                    </span>
                                    <input type="password" class="form-control" id="newPassword" name="newPassword">
                                    <span class="input-group-text password-toggle" onclick="togglePassword('newPassword')">
                                        <i class="bi bi-eye"></i>
                                    </span>
                                </div>
                                <small class="info-text">Minimal 8 karakter, mengandung huruf besar, huruf kecil, dan angka</small>
                            </div>
                            
                            <div class="mb-4">
                                <label for="confirmPassword" class="form-label">Konfirmasi Password Baru</label>
                                <div class="input-group">
                                    <span class="input-group-text">
                                        <i class="bi bi-lock-fill"></i>
                                    </span>
                                    <input type="password" class="form-control" id="confirmPassword" name="confirmPassword">
                                    <span class="input-group-text password-toggle" onclick="togglePassword('confirmPassword')">
                                        <i class="bi bi-eye"></i>
                                    </span>
                                </div>
                            </div>
                        </div>
                        
                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-check-circle"></i> Simpan Perubahan
                            </button>
                            <a href="my-ads.php" class="btn btn-outline-primary">
                                <i class="bi bi-arrow-left"></i> Kembali
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function togglePassword(fieldId) {
            const field = document.getElementById(fieldId);
            const icon = event.target.closest('.password-toggle').querySelector('i');
            
            if (field.type === 'password') {
                field.type = 'text';
                icon.classList.remove('bi-eye');
                icon.classList.add('bi-eye-slash');
            } else {
                field.type = 'password';
                icon.classList.remove('bi-eye-slash');
                icon.classList.add('bi-eye');
            }
        }
        
        // Form validation on client side
        document.querySelector('form').addEventListener('submit', function(e) {
            const name = document.getElementById('name').value.trim();
            const email = document.getElementById('email').value.trim();
            const whatsapp = document.getElementById('whatsapp').value.trim();
            const currentPassword = document.getElementById('currentPassword').value;
            const newPassword = document.getElementById('newPassword').value;
            const confirmPassword = document.getElementById('confirmPassword').value;
            
            // Name validation
            if (name.length < 2 || name.length > 100) {
                e.preventDefault();
                alert('Nama harus 2-100 karakter');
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
            
            // Password validation (only if user wants to change password)
            if (currentPassword || newPassword || confirmPassword) {
                if (!currentPassword) {
                    e.preventDefault();
                    alert('Password saat ini wajib diisi untuk mengubah password');
                    return false;
                }
                
                if (newPassword.length < 8) {
                    e.preventDefault();
                    alert('Password baru minimal 8 karakter');
                    return false;
                }
                
                if (!newPassword.match(/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).+$/)) {
                    e.preventDefault();
                    alert('Password baru harus mengandung huruf besar, huruf kecil, dan angka');
                    return false;
                }
                
                if (newPassword !== confirmPassword) {
                    e.preventDefault();
                    alert('Password baru tidak cocok');
                    return false;
                }
            }
            
            return true;
        });
    </script>
</body>
</html>
