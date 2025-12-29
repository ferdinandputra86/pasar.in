<?php
require_once 'config.php';

// Redirect if user is not logged in
if (!isLoggedIn()) {
    $_SESSION['redirect_after_login'] = 'post-ads.php';
    redirect('login.php');
}

$errors = [];
$success = '';
$uploadedImages = [];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Get and clean input data
    $categoryId = (int)($_POST['category_id'] ?? 0);
    $title = cleanInput($_POST['title'] ?? '');
    $description = cleanInput($_POST['description'] ?? '');
    $price = $_POST['price'] ?? '';
    $location = cleanInput($_POST['location'] ?? '');
    $customLocation = cleanInput($_POST['custom_location'] ?? '');
    
    // Use custom location if provided, otherwise use selected location
    $finalLocation = !empty($customLocation) ? $customLocation : $location;
    
    // Validation
    if (empty($categoryId) || $categoryId <= 0) {
        $errors[] = 'Kategori wajib dipilih';
    }
    
    if (empty($title)) {
        $errors[] = 'Judul iklan wajib diisi';
    } elseif (strlen($title) > 150) {
        $errors[] = 'Judul iklan maksimal 150 karakter';
    }
    
    if (empty($description)) {
        $errors[] = 'Deskripsi wajib diisi';
    }
    
    if (empty($price)) {
        $errors[] = 'Harga wajib diisi';
    } elseif (!is_numeric($price) || $price <= 0) {
        $errors[] = 'Harga harus angka positif';
    }
    
    if (empty($finalLocation)) {
        $errors[] = 'Lokasi wajib diisi (pilih dari daftar atau isi lokasi baru)';
    } elseif (strlen($finalLocation) > 100) {
        $errors[] = 'Lokasi maksimal 100 karakter';
    }
    
    // Handle image uploads
    if (isset($_FILES['images']) && !empty($_FILES['images']['name'][0])) {
        $imageFiles = $_FILES['images'];
        $allowedTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        $maxFileSize = MAX_FILE_SIZE;
        $maxImages = 8;
        
        for ($i = 0; $i < count($imageFiles['name']); $i++) {
            if ($i >= $maxImages) break;
            
            if ($imageFiles['error'][$i] === UPLOAD_ERR_OK) {
                $fileName = $imageFiles['name'][$i];
                $fileTmpName = $imageFiles['tmp_name'][$i];
                $fileSize = $imageFiles['size'][$i];
                $fileType = $imageFiles['type'][$i];
                
                // Validate file
                if (!in_array($fileType, $allowedTypes)) {
                    $errors[] = "File $fileName bukan gambar yang valid (JPG, PNG, WebP, GIF)";
                    continue;
                }
                
                if ($fileSize > $maxFileSize) {
                    $errors[] = "File $fileName terlalu besar (maks 5MB)";
                    continue;
                }
                
                // Generate unique filename
                $fileExtension = pathinfo($fileName, PATHINFO_EXTENSION);
                $newFileName = uniqid('ad_', true) . '.' . $fileExtension;
                $uploadPath = UPLOAD_PATH . $newFileName;
                
                // Create upload directory if not exists
                if (!file_exists(UPLOAD_PATH)) {
                    mkdir(UPLOAD_PATH, 0777, true);
                }
                
                // Move file
                if (move_uploaded_file($fileTmpName, $uploadPath)) {
                    $uploadedImages[] = $newFileName;
                } else {
                    $errors[] = "Gagal mengupload file $fileName";
                }
            }
        }
    }
    
    // If no errors, proceed with ad creation
    if (empty($errors)) {
        try {
            $database = new Database();
            $conn = $database->getConnection();
            
            // Start transaction
            $conn->beginTransaction();
            
            // Create ad
            $stmt = $conn->prepare("INSERT INTO ads (user_id, category_id, title, description, price, location) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $_SESSION['user_id'],
                $categoryId,
                $title,
                $description,
                (float)$price,
                $finalLocation
            ]);
            
            $adId = $conn->lastInsertId();
            
            // Add images if any
            if (!empty($uploadedImages)) {
                $stmt = $conn->prepare("INSERT INTO ad_images (ad_id, image_path) VALUES (?, ?)");
                foreach ($uploadedImages as $filename) {
                    $stmt->execute([$adId, UPLOAD_PATH . $filename]);
                }
            }
            
            // Commit transaction
            $conn->commit();
            
            $success = 'Iklan berhasil dipasang! Iklan Anda akan segera ditayangkan.';
            
            // Redirect to ad detail after 2 seconds
            header('refresh:2;url=detail.php?id=' . $adId);
            
        } catch (PDOException $e) {
            // Rollback transaction
            if (isset($conn)) {
                $conn->rollBack();
            }
            
            $errors[] = 'Terjadi kesalahan. Silakan coba lagi.';
            error_log("Ad creation error: " . $e->getMessage());
            
            // Show detailed error for debugging
            $errors[] = "Debug: " . $e->getMessage();
            
            // Clean up uploaded images on error
            foreach ($uploadedImages as $filename) {
                $filePath = UPLOAD_PATH . $filename;
                if (file_exists($filePath)) {
                    unlink($filePath);
                }
            }
        }
    }
}

// Get categories for dropdown
$categories = [];
try {
    $database = new Database();
    $conn = $database->getConnection();
    $stmt = $conn->query("SELECT * FROM categories ORDER BY name");
    $categories = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Error getting categories: " . $e->getMessage());
}

// Get unique locations from existing ads for dropdown
$locations = [];
try {
    $database = new Database();
    $conn = $database->getConnection();
    $stmt = $conn->query("SELECT DISTINCT location FROM ads WHERE location IS NOT NULL AND location != '' ORDER BY location");
    $locations = $stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    error_log("Error getting locations: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pasang Iklan - pasar.in</title>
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
        
        .form-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            padding: 40px;
            margin-top: 30px;
            margin-bottom: 50px;
        }
        
        .form-control, .form-select {
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            padding: 12px 15px;
            font-size: 1rem;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--secondary-color);
            box-shadow: 0 0 0 0.2rem rgba(0, 212, 170, 0.25);
        }
        
        .btn-post {
            background-color: var(--secondary-color);
            color: var(--primary-color);
            border: none;
            border-radius: 8px;
            padding: 12px 30px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-post:hover {
            background-color: #00b894;
            color: var(--primary-color);
            transform: translateY(-2px);
        }
        
        .image-upload-area {
            border: 2px dashed #e0e0e0;
            border-radius: 8px;
            padding: 40px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
            background-color: #fafafa;
        }
        
        .image-upload-area:hover {
            border-color: var(--secondary-color);
            background-color: #f0fffc;
        }
        
        .image-preview {
            width: 100px;
            height: 100px;
            object-fit: cover;
            border-radius: 8px;
            margin: 5px;
            cursor: pointer;
            border: 2px solid transparent;
            transition: all 0.3s ease;
        }
        
        .image-preview:hover {
            border-color: var(--secondary-color);
        }
        
        .image-preview-container {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 20px;
        }
        
        .remove-image {
            position: absolute;
            top: -5px;
            right: -5px;
            background: var(--accent-color);
            color: white;
            border: none;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            font-size: 12px;
            cursor: pointer;
            display: none;
        }
        
        .image-wrapper {
            position: relative;
            display: inline-block;
        }
        
        .image-wrapper:hover .remove-image {
            display: block;
        }
        
        .category-card {
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            padding: 15px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
            background: white;
        }
        
        .category-card:hover {
            border-color: var(--secondary-color);
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .category-card.selected {
            border-color: var(--secondary-color);
            background-color: #f0fffc;
        }
        
        .category-icon {
            font-size: 2rem;
            color: var(--secondary-color);
            margin-bottom: 10px;
        }
        
        .step-indicator {
            display: flex;
            justify-content: space-between;
            margin-bottom: 40px;
        }
        
        .step {
            flex: 1;
            text-align: center;
            position: relative;
        }
        
        .step::after {
            content: '';
            position: absolute;
            top: 20px;
            left: 50%;
            width: 100%;
            height: 2px;
            background: #e0e0e0;
            z-index: -1;
        }
        
        .step:last-child::after {
            display: none;
        }
        
        .step.active .step-number {
            background-color: var(--secondary-color);
            color: var(--primary-color);
        }
        
        .step.completed .step-number {
            background-color: var(--primary-color);
            color: white;
        }
        
        .step-number {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #e0e0e0;
            color: #666;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-bottom: 10px;
        }
        
        .price-input-group {
            position: relative;
        }
        
        .price-prefix {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #666;
            font-weight: 600;
        }
        
        .price-input {
            padding-left: 50px;
        }
        
        .character-count {
            font-size: 0.85rem;
            color: #666;
            text-align: right;
            margin-top: 5px;
        }
        
        .tips-box {
            background-color: #f0fffc;
            border-left: 4px solid var(--secondary-color);
            padding: 15px;
            margin-top: 20px;
            border-radius: 4px;
        }
        
        .tips-box h6 {
            color: var(--primary-color);
            margin-bottom: 10px;
        }
        
        .tips-box ul {
            margin-bottom: 0;
            font-size: 0.9rem;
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
            <div class="d-flex">
                <a href="index.php" class="btn btn-outline-primary me-2">Kembali</a>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="container">
        <div class="form-container">
            <h2 class="mb-4">Pasang Iklan Baru</h2>
            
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
            
            <form method="POST" action="" enctype="multipart/form-data" id="postAdForm">
                <!-- Category Selection -->
                <div class="mb-4">
                    <label for="category_id" class="form-label">Pilih Kategori <span class="text-danger">*</span></label>
                    <select class="form-select" id="category_id" name="category_id" required>
                        <option value="">-- Pilih Kategori --</option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?php echo $category['id']; ?>" 
                                    <?php echo (isset($_POST['category_id']) && $_POST['category_id'] == $category['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($category['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <!-- Title -->
                <div class="mb-4">
                    <label for="title" class="form-label">Judul Iklan <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="title" name="title" 
                           placeholder="Contoh: iPhone 13 Pro Max 256GB Excellent Condition"
                           value="<?php echo htmlspecialchars($_POST['title'] ?? ''); ?>" required
                           maxlength="150">
                    <div class="character-count">
                        <span id="titleCount">0</span>/150 karakter
                    </div>
                    <div class="tips-box">
                        <h6><i class="bi bi-lightbulb"></i> Tips Judul</h6>
                        <ul>
                            <li>Sertakan merek, model, dan kondisi</li>
                            <li>Gunakan kata kunci yang relevan</li>
                            <li>Hindari huruf kapital berlebihan</li>
                        </ul>
                    </div>
                </div>
                
                <!-- Description -->
                <div class="mb-4">
                    <label for="description" class="form-label">Deskripsi <span class="text-danger">*</span></label>
                    <textarea class="form-control" id="description" name="description" rows="6" 
                              placeholder="Jelaskan detail produk, kondisi, usia pemakaian, alasan jual, dll..."
                              required maxlength="5000"><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
                    <div class="character-count">
                        <span id="descCount">0</span>/5000 karakter
                    </div>
                    <div class="tips-box">
                        <h6><i class="bi bi-lightbulb"></i> Tips Deskripsi</h6>
                        <ul>
                            <li>Jelaskan kondisi produk secara jujur</li>
                            <li>Sertakan spesifikasi penting</li>
                            <li>Sebutkan kelengkapan yang ada</li>
                            <li>Informasikan alasan menjual (opsional)</li>
                        </ul>
                    </div>
                </div>
                
                <!-- Images -->
                <div class="mb-4">
                    <label class="form-label">Foto Produk <small class="text-muted">(Maks 8 foto, JPG/PNG/WebP, maks 5MB per foto)</small></label>
                    <div class="image-upload-area" id="imageUploadArea">
                        <i class="bi bi-cloud-upload" style="font-size: 3rem; color: var(--secondary-color);"></i>
                        <h5 class="mt-3">Klik atau seret foto ke sini</h5>
                        <p class="text-muted">Upload foto terbaik produk Anda</p>
                        <input type="file" id="imageInput" name="images[]" multiple accept="image/*" style="display: none;">
                    </div>
                    <div class="image-preview-container" id="imagePreviewContainer"></div>
                </div>
                
                <!-- Location -->
                <div class="row mb-4">
                    <div class="col-md-6">
                        <label for="location" class="form-label">Lokasi <span class="text-danger">*</span></label>
                        <select class="form-select" id="location" name="location" required>
                            <option value="">-- Pilih Lokasi --</option>
                            <?php foreach ($locations as $location): ?>
                                <option value="<?php echo htmlspecialchars($location); ?>" 
                                        <?php echo (isset($_POST['location']) && $_POST['location'] == $location) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($location); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted">Pilih lokasi dari daftar atau tambahkan baru</small>
                    </div>
                    
                    <div class="col-md-6">
                        <label for="custom_location" class="form-label">Lokasi Baru (Opsional)</label>
                        <input type="text" class="form-control" id="custom_location" name="custom_location" 
                               placeholder="Masukkan lokasi baru jika tidak ada di daftar"
                               value="<?php echo htmlspecialchars($_POST['custom_location'] ?? ''); ?>"
                               maxlength="100">
                        <small class="text-muted">Isi jika lokasi Anda tidak ada di daftar</small>
                    </div>
                </div>
                    
                    <!-- Price -->
                    <div class="col-md-6">
                        <label for="price" class="form-label">Harga <span class="text-danger">*</span></label>
                        <div class="price-input-group">
                            <span class="price-prefix">Rp</span>
                            <input type="number" class="form-control price-input" id="price" name="price" 
                                   placeholder="0" value="<?php echo htmlspecialchars($_POST['price'] ?? ''); ?>" required
                                   min="0" max="999999999999">
                        </div>
                    </div>
                </div>
                
                <!-- Negotiable -->
                <div class="mb-4">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="negotiable" name="negotiable" 
                               <?php echo isset($_POST['negotiable']) ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="negotiable">
                            Harga bisa nego
                        </label>
                    </div>
                </div>
                
                <!-- Submit Buttons -->
                <div class="d-flex justify-content-between">
                    <a href="index.php" class="btn btn-secondary">
                        <i class="bi bi-arrow-left"></i> Batal
                    </a>
                    <button type="submit" class="btn btn-post">
                        <i class="bi bi-check-circle"></i> Pasang Iklan
                    </button>
                </div>
            </form>
        </div>
    </div>
                                    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Character counters
            const titleInput = document.getElementById('title');
            const descInput = document.getElementById('description');
            const titleCount = document.getElementById('titleCount');
            const descCount = document.getElementById('descCount');
            
            titleInput.addEventListener('input', function() {
                titleCount.textContent = this.value.length;
            });
            
            descInput.addEventListener('input', function() {
                descCount.textContent = this.value.length;
            });
            
            // Image upload functionality
            const imageUploadArea = document.getElementById('imageUploadArea');
            const imageInput = document.getElementById('imageInput');
            const imagePreviewContainer = document.getElementById('imagePreviewContainer');
            let uploadedFiles = [];
            
            imageUploadArea.addEventListener('click', function() {
                imageInput.click();
            });
            
            // Drag and drop
            imageUploadArea.addEventListener('dragover', function(e) {
                e.preventDefault();
                this.style.borderColor = 'var(--secondary-color)';
                this.style.backgroundColor = '#f0fffc';
            });
            
            imageUploadArea.addEventListener('dragleave', function(e) {
                e.preventDefault();
                this.style.borderColor = '#e0e0e0';
                this.style.backgroundColor = '#fafafa';
            });
            
            imageUploadArea.addEventListener('drop', function(e) {
                e.preventDefault();
                this.style.borderColor = '#e0e0e0';
                this.style.backgroundColor = '#fafafa';
                
                const files = Array.from(e.dataTransfer.files).filter(file => file.type.startsWith('image/'));
                handleImageFiles(files);
            });
            
            imageInput.addEventListener('change', function() {
                handleImageFiles(Array.from(this.files));
            });
            
            function handleImageFiles(files) {
                const maxFiles = 8;
                const maxSize = 5 * 1024 * 1024; // 5MB
                const allowedTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
                
                files.forEach(file => {
                    if (uploadedFiles.length >= maxFiles) {
                        alert('Maksimal 8 foto');
                        return;
                    }
                    
                    if (!allowedTypes.includes(file.type)) {
                        alert('File ' + file.name + ' bukan gambar yang valid');
                        return;
                    }
                    
                    if (file.size > maxSize) {
                        alert('File ' + file.name + ' terlalu besar (maks 5MB)');
                        return;
                    }
                    
                    uploadedFiles.push(file);
                    displayImagePreview(file);
                });
                
                // Update file input
                const dataTransfer = new DataTransfer();
                uploadedFiles.forEach(file => dataTransfer.items.add(file));
                imageInput.files = dataTransfer.files;
            }
            
            function displayImagePreview(file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const wrapper = document.createElement('div');
                    wrapper.className = 'image-wrapper';
                    wrapper.style.position = 'relative';
                    wrapper.style.display = 'inline-block';
                    
                    const img = document.createElement('img');
                    img.src = e.target.result;
                    img.className = 'image-preview';
                    
                    const removeBtn = document.createElement('button');
                    removeBtn.type = 'button';
                    removeBtn.className = 'remove-image';
                    removeBtn.innerHTML = '<i class="bi bi-x"></i>';
                    removeBtn.onclick = function() {
                        wrapper.remove();
                        const index = uploadedFiles.indexOf(file);
                        if (index > -1) {
                            uploadedFiles.splice(index, 1);
                        }
                        
                        // Update file input
                        const dataTransfer = new DataTransfer();
                        uploadedFiles.forEach(file => dataTransfer.items.add(file));
                        imageInput.files = dataTransfer.files;
                    };
                    
                    wrapper.appendChild(img);
                    wrapper.appendChild(removeBtn);
                    imagePreviewContainer.appendChild(wrapper);
                };
                reader.readAsDataURL(file);
            }
            
            // Form validation
            const form = document.getElementById('postAdForm');
            form.addEventListener('submit', function(e) {
                const categoryId = document.getElementById('category_id').value;
                const title = document.getElementById('title').value.trim();
                const description = document.getElementById('description').value.trim();
                const price = document.getElementById('price').value;
                const location = document.getElementById('location').value;
                const customLocation = document.getElementById('custom_location').value.trim();
                
                // Use custom location if provided, otherwise use selected location
                const finalLocation = customLocation || location;
                
                // Client-side validation
                if (!categoryId || categoryId <= 0) {
                    e.preventDefault();
                    alert('Pilih kategori terlebih dahulu');
                    return false;
                }
                
                if (title.length < 1 || title.length > 150) {
                    e.preventDefault();
                    alert('Judul iklan maksimal 150 karakter');
                    return false;
                }
                
                if (description.length < 1) {
                    e.preventDefault();
                    alert('Deskripsi wajib diisi');
                    return false;
                }
                
                if (!price || price <= 0) {
                    e.preventDefault();
                    alert('Harga harus angka positif');
                    return false;
                }
                
                if (!finalLocation || finalLocation.length > 100) {
                    e.preventDefault();
                    alert('Lokasi wajib diisi (pilih dari daftar atau isi lokasi baru)');
                    return false;
                }
                
                // Allow form to submit to server
                return true;
            });
        });
    </script>
</body>
</html>
