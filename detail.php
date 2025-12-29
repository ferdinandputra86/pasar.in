<?php
require_once 'config.php';

// Get ad ID from URL
$ad_id = (int)($_GET['id'] ?? 0);

if ($ad_id <= 0) {
    header('Location: index.php');
    exit;
}

// Get ad details from database
$ad = null;
$images = [];
$seller = null;

try {
    $database = new Database();
    $conn = $database->getConnection();
    
    // Get ad details with category and user info
    $stmt = $conn->prepare("
        SELECT a.*, c.name as category_name, c.icon as category_icon,
               u.name as seller_name, u.email as seller_email, u.created_at as seller_join_date
        FROM ads a 
        LEFT JOIN categories c ON a.category_id = c.id 
        LEFT JOIN users u ON a.user_id = u.id 
        WHERE a.id = ?
    ");
    $stmt->execute([$ad_id]);
    $ad = $stmt->fetch();
    
    if (!$ad) {
        header('Location: index.php');
        exit;
    }
    
    // Get ad images
    $stmt = $conn->prepare("SELECT image_path FROM ad_images WHERE ad_id = ? ORDER BY id");
    $stmt->execute([$ad_id]);
    $images = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
} catch (Exception $e) {
    error_log("Error getting ad details: " . $e->getMessage());
    header('Location: index.php');
    exit;
}

// Get related ads (same category, different ad)
$related_ads = [];
try {
    $database = new Database();
    $conn = $database->getConnection();
    
    $stmt = $conn->prepare("
        SELECT a.*, GROUP_CONCAT(ai.image_path) as images
        FROM ads a 
        LEFT JOIN ad_images ai ON a.id = ai.ad_id 
        WHERE a.category_id = ? AND a.id != ? 
        GROUP BY a.id 
        ORDER BY a.created_at DESC 
        LIMIT 4
    ");
    $stmt->execute([$ad['category_id'], $ad_id]);
    $related_ads = $stmt->fetchAll();
    
} catch (Exception $e) {
    error_log("Error getting related ads: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($ad['title']); ?> - pasar.in</title>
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
        
        .main-image {
            width: 100%;
            height: 400px;
            object-fit: cover;
            border-radius: 8px;
            background: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #999;
        }
        
        .thumbnail {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: 4px;
            cursor: pointer;
            border: 2px solid transparent;
            background: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #999;
        }
        
        .thumbnail.active {
            border-color: var(--secondary-color);
        }
        
        .price-tag {
            font-size: 2rem;
            font-weight: bold;
            color: var(--accent-color);
        }
        
        .seller-card {
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            padding: 20px;
            background: white;
        }
        
        .chat-btn {
            background-color: var(--secondary-color);
            color: var(--primary-color);
            border: none;
            padding: 12px 20px;
            border-radius: 8px;
            font-weight: 600;
            width: 100%;
            margin-bottom: 10px;
        }
        
        .chat-btn:hover {
            background-color: #00b894;
            color: var(--primary-color);
        }
        
        .related-ad-card {
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            overflow: hidden;
            transition: all 0.3s ease;
            background: white;
            text-decoration: none;
            color: inherit;
            display: block;
        }
        
        .related-ad-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            color: inherit;
        }
        
        .related-ad-image {
            height: 150px;
            object-fit: cover;
            width: 100%;
            background: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #999;
        }
        
        .breadcrumb {
            background: transparent;
            padding: 0;
            margin-bottom: 20px;
        }
        
        .breadcrumb-item + .breadcrumb-item::before {
            content: ">";
            color: #666;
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
                        <a class="nav-link" href="#"><i class="bi bi-geo-alt"></i> Indonesia</a>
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

    <!-- Breadcrumb -->
    <div class="container mt-3">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none">Beranda</a></li>
                <li class="breadcrumb-item"><a href="index.php?category=<?php echo $ad['category_id']; ?>" class="text-decoration-none"><?php echo htmlspecialchars($ad['category_name']); ?></a></li>
                <li class="breadcrumb-item active"><?php echo htmlspecialchars($ad['title']); ?></li>
            </ol>
        </nav>
    </div>

    <!-- Content -->
    <div class="container mt-4">
        <div class="row">
            <div class="col-lg-8">
                <!-- Main Image -->
                <?php if (!empty($images)): ?>
                    <?php 
                    $first_image = $images[0];
                    $first_image_exists = file_exists($first_image);
                    ?>
                    <div class="main-image mb-3">
                        <?php if ($first_image_exists): ?>
                            <img src="<?php echo htmlspecialchars($first_image); ?>" alt="<?php echo htmlspecialchars($ad['title']); ?>" class="w-100 h-100" style="object-fit: cover;">
                        <?php else: ?>
                            <i class="bi bi-image" style="font-size: 4rem;"></i>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Thumbnails -->
                    <?php if (count($images) > 1): ?>
                        <div class="d-flex gap-2 mb-4">
                            <?php foreach ($images as $index => $image): ?>
                                <div class="thumbnail <?php echo $index === 0 ? 'active' : ''; ?>" 
                                     onclick="changeMainImage('<?php echo htmlspecialchars($image); ?>', this)">
                                    <?php if (file_exists($image)): ?>
                                        <img src="<?php echo htmlspecialchars($image); ?>" alt="Thumbnail <?php echo $index + 1; ?>" class="w-100 h-100" style="object-fit: cover;">
                                    <?php else: ?>
                                        <i class="bi bi-image"></i>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="main-image mb-3">
                        <i class="bi bi-image" style="font-size: 4rem;"></i>
                    </div>
                <?php endif; ?>

                <!-- Ad Details -->
                <div class="bg-white p-4 rounded">
                    <h2><?php echo htmlspecialchars($ad['title']); ?></h2>
                    <div class="price-tag mb-3">Rp <?php echo number_format($ad['price'], 0, ',', '.'); ?></div>
                    <div class="location-info mb-3">
                        <i class="bi bi-geo-alt"></i> <?php echo htmlspecialchars($ad['location']); ?>
                    </div>
                    
                    <div class="mb-3">
                        <span class="badge bg-light text-dark">
                            <i class="<?php echo htmlspecialchars($ad['category_icon']); ?>"></i> 
                            <?php echo htmlspecialchars($ad['category_name']); ?>
                        </span>
                        <small class="text-muted ms-3">
                            <i class="bi bi-clock"></i> 
                            <?php echo date('d M Y, H:i', strtotime($ad['created_at'])); ?>
                        </small>
                    </div>
                    
                    <h4>Deskripsi</h4>
                    <p class="text-prewrap"><?php echo nl2br(htmlspecialchars($ad['description'])); ?></p>
                </div>
            </div>
            
            <div class="col-lg-4">
                <div class="seller-card">
                    <h5>Penjual</h5>
                    <div class="d-flex align-items-center mb-3">
                        <div class="seller-avatar me-3">
                            <div style="width: 50px; height: 50px; border-radius: 50%; background: var(--secondary-color); display: flex; align-items: center; justify-content: center; color: var(--primary-color);">
                                <i class="bi bi-person"></i>
                            </div>
                        </div>
                        <div>
                            <h6 class="mb-0"><?php echo htmlspecialchars($ad['seller_name']); ?></h6>
                            <small class="text-muted">Bergabung <?php echo date('M Y', strtotime($ad['seller_join_date'])); ?></small>
                        </div>
                    </div>
                    
                    <button class="chat-btn" onclick="startChat()">
                        <i class="bi bi-chat-dots"></i> Chat Penjual
                    </button>
                    
                    <div class="mt-3">
                        <small class="text-muted">
                            <i class="bi bi-shield-check"></i> Pembayaran aman
                        </small>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Related Ads -->
        <?php if (!empty($related_ads)): ?>
            <div class="mt-5">
                <h3 class="mb-4">Iklan Terkait</h3>
                <div class="row">
                    <?php foreach ($related_ads as $related_ad): ?>
                        <div class="col-lg-3 col-md-4 col-sm-6 mb-4">
                            <a href="detail.php?id=<?php echo $related_ad['id']; ?>" class="related-ad-card">
                                <?php 
                                $related_images = explode(',', $related_ad['images']);
                                $related_first_image = !empty($related_images[0]) ? $related_images[0] : '';
                                ?>
                                <div class="related-ad-image">
                                    <?php if ($related_first_image && file_exists($related_first_image)): ?>
                                        <img src="<?php echo htmlspecialchars($related_first_image); ?>" alt="<?php echo htmlspecialchars($related_ad['title']); ?>" class="w-100 h-100" style="object-fit: cover;">
                                    <?php else: ?>
                                        <i class="bi bi-image" style="font-size: 2rem;"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="p-3">
                                    <h6 class="mb-2"><?php echo htmlspecialchars($related_ad['title']); ?></h6>
                                    <div class="text-primary fw-bold">Rp <?php echo number_format($related_ad['price'], 0, ',', '.'); ?></div>
                                    <small class="text-muted">
                                        <i class="bi bi-geo-alt"></i> <?php echo htmlspecialchars($related_ad['location']); ?>
                                    </small>
                                </div>
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Footer -->
    <footer class="footer mt-5">
        <div class="container">
            <div class="text-center py-3">
                <small>&copy; 2024 pasar.in. Hak Cipta Dilindungi.</small>
            </div>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function changeMainImage(imageSrc, thumbnail) {
            const mainImage = document.querySelector('.main-image');
            const imageExists = imageSrc && imageSrc.trim() !== '';
            
            if (imageExists) {
                mainImage.innerHTML = `<img src="${imageSrc}" alt="Product Image" class="w-100 h-100" style="object-fit: cover;">`;
            } else {
                mainImage.innerHTML = '<i class="bi bi-image" style="font-size: 4rem;"></i>';
            }
            
            // Update active thumbnail
            document.querySelectorAll('.thumbnail').forEach(thumb => {
                thumb.classList.remove('active');
            });
            thumbnail.classList.add('active');
        }
        
        function startChat() {
            <?php if (isLoggedIn()): ?>
                alert('Fitur chat akan segera tersedia!');
            <?php else: ?>
                if (confirm('Anda harus login untuk mengirim pesan. Ingin login sekarang?')) {
                    window.location.href = 'login.php';
                }
            <?php endif; ?>
        }
    </script>
</body>
</html>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
