<?php
require_once 'config.php';

// Redirect if user is not logged in
if (!isLoggedIn()) {
    redirect('login.php');
}

// Get current user ID
$user_id = $_SESSION['user_id'];

// Pagination settings
$page = (int)($_GET['page'] ?? 1);
$limit = 12;
$offset = ($page - 1) * $limit;

// Get user's ads
$ads = [];
$total_ads = 0;
$total_pages = 0;

try {
    $database = new Database();
    $conn = $database->getConnection();
    
    // Get total ads count for this user
    $stmt = $conn->prepare("SELECT COUNT(*) as total FROM ads WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $total_ads = $stmt->fetch()['total'];
    $total_pages = ceil($total_ads / $limit);
    
    // Get user's ads with images
    $stmt = $conn->prepare("
        SELECT a.*, c.name as category_name, c.icon as category_icon,
               GROUP_CONCAT(ai.image_path) as images
        FROM ads a 
        LEFT JOIN categories c ON a.category_id = c.id 
        LEFT JOIN ad_images ai ON a.id = ai.ad_id 
        WHERE a.user_id = ? 
        GROUP BY a.id 
        ORDER BY a.created_at DESC 
        LIMIT ? OFFSET ?
    ");
    $stmt->execute([$user_id, $limit, $offset]);
    $ads = $stmt->fetchAll();
    
} catch (Exception $e) {
    error_log("Error getting user ads: " . $e->getMessage());
}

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
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iklan Saya - pasar.in</title>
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
        
        .user-card {
            background: linear-gradient(135deg, var(--primary-color), #003d42);
            color: white;
            border-radius: 12px;
            padding: 30px;
            margin-bottom: 30px;
        }
        
        .user-avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: var(--secondary-color);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary-color);
            font-size: 2rem;
            margin-bottom: 20px;
        }
        
        .stats-card {
            background: white;
            border-radius: 8px;
            padding: 20px;
            text-align: center;
            border: 1px solid #e0e0e0;
            transition: transform 0.3s ease;
        }
        
        .stats-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .stats-number {
            font-size: 2rem;
            font-weight: bold;
            color: var(--primary-color);
        }
        
        .ad-card {
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            overflow: hidden;
            transition: all 0.3s ease;
            background: white;
            text-decoration: none;
            color: inherit;
            display: block;
            height: 100%;
        }
        
        .ad-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            color: inherit;
        }
        
        .ad-image {
            height: 200px;
            object-fit: cover;
            width: 100%;
            background: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #999;
        }
        
        .ad-title {
            font-size: 1rem;
            font-weight: 600;
            margin-bottom: 8px;
            color: var(--primary-color);
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            line-clamp: 2;
            box-orient: vertical;
        }
        
        .ad-price {
            font-size: 1.1rem;
            font-weight: bold;
            color: var(--accent-color);
            margin-bottom: 8px;
        }
        
        .ad-location {
            font-size: 0.9rem;
            color: #666;
            margin-bottom: 8px;
        }
        
        .ad-category {
            font-size: 0.8rem;
            color: #999;
        }
        
        .ad-date {
            font-size: 0.8rem;
            color: #999;
        }
        
        .action-buttons {
            position: absolute;
            top: 10px;
            right: 10px;
            display: flex;
            gap: 5px;
            opacity: 0;
            transition: opacity 0.3s ease;
        }
        
        .ad-card:hover .action-buttons {
            opacity: 1;
        }
        
        .action-btn {
            width: 35px;
            height: 35px;
            border-radius: 50%;
            border: none;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.9rem;
            transition: all 0.3s ease;
        }
        
        .edit-btn {
            background: var(--secondary-color);
            color: var(--primary-color);
        }
        
        .delete-btn {
            background: #dc3545;
            color: white;
        }
        
        .action-btn:hover {
            transform: scale(1.1);
        }
        
        .no-ads {
            text-align: center;
            padding: 60px 20px;
            color: #999;
        }
        
        .no-ads i {
            font-size: 4rem;
            margin-bottom: 20px;
        }
        
        .pagination {
            justify-content: center;
            margin-top: 30px;
        }
        
        .page-link {
            color: var(--primary-color);
            border-color: #e0e0e0;
        }
        
        .page-link:hover {
            color: white;
            background-color: var(--primary-color);
            border-color: var(--primary-color);
        }
        
        .page-item.active .page-link {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
        }
        
        .floating-btn {
            position: fixed;
            bottom: 30px;
            right: 30px;
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: var(--secondary-color);
            color: var(--primary-color);
            border: none;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
            transition: all 0.3s ease;
            z-index: 1000;
        }
        
        .floating-btn:hover {
            transform: scale(1.1);
            background: #00b894;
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
    <div class="container mt-4">
        <!-- User Profile Card -->
        <div class="user-card">
            <div class="row align-items-center">
                <div class="col-md-3 text-center">
                    <div class="user-avatar">
                        <i class="bi bi-person"></i>
                    </div>
                    <h4><?php echo htmlspecialchars($user_info['name'] ?? 'User'); ?></h4>
                    <small>Bergabung sejak <?php echo date('M Y', strtotime($user_info['created_at'] ?? '')); ?></small>
                </div>
                <div class="col-md-9">
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <div class="stats-card">
                                <div class="stats-number"><?php echo $total_ads; ?></div>
                                <div class="text-muted">Total Iklan</div>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <div class="stats-card">
                                <div class="stats-number">
                                    <?php 
                                    $active_ads = 0;
                                    foreach ($ads as $ad) {
                                        // Consider all ads as active since status column doesn't exist
                                        $active_ads++;
                                    }
                                    echo $active_ads;
                                    ?>
                                </div>
                                <div class="text-muted">Iklan Aktif</div>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <div class="stats-card">
                                <div class="stats-number">
                                    <?php 
                                    $views_total = 0;
                                    foreach ($ads as $ad) {
                                        // Add default views since views column doesn't exist
                                        $views_total += 0;
                                    }
                                    echo number_format($views_total);
                                    ?>
                                </div>
                                <div class="text-muted">Total Views</div>
                            </div>
                        </div>
                    </div>
                    <div class="row mt-3">
                        <div class="col-md-6">
                            <div class="d-flex align-items-center mb-2">
                                <i class="bi bi-envelope me-2"></i>
                                <small><?php echo htmlspecialchars($user_info['email'] ?? ''); ?></small>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="d-flex align-items-center mb-2">
                                <i class="bi bi-whatsapp me-2"></i>
                                <small><?php echo htmlspecialchars($user_info['whatsapp'] ?? ''); ?></small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Ads Section -->
        <section class="py-4">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h3>Iklan Saya</h3>
                <div>
                    <button class="btn btn-outline-primary btn-sm me-2" onclick="toggleView()">
                        <i class="bi bi-grid"></i> Grid
                    </button>
                    <a href="post-ads.php" class="btn btn-primary btn-sm">
                        <i class="bi bi-plus-circle"></i> Tambah Iklan
                    </a>
                </div>
            </div>
            
            <?php if (!empty($ads)): ?>
                <div class="row" id="adsContainer">
                    <?php foreach ($ads as $ad): ?>
                        <div class="col-lg-3 col-md-4 col-sm-6 mb-4">
                            <div class="ad-card position-relative">
                                <div class="action-buttons">
                                    <button class="action-btn edit-btn" onclick="editAd(<?php echo $ad['id']; ?>)" title="Edit">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <button class="action-btn delete-btn" onclick="deleteAd(<?php echo $ad['id']; ?>)" title="Hapus">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </div>
                                
                                <?php 
                                $images = explode(',', $ad['images']);
                                $first_image = !empty($images[0]) ? $images[0] : '';
                                ?>
                                <div class="ad-image">
                                    <?php if ($first_image && file_exists($first_image)): ?>
                                        <img src="<?php echo htmlspecialchars($first_image); ?>" alt="<?php echo htmlspecialchars($ad['title']); ?>" class="w-100 h-100" style="object-fit: cover;">
                                    <?php else: ?>
                                        <i class="bi bi-image" style="font-size: 2rem;"></i>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="p-3">
                                    <div class="ad-title"><?php echo htmlspecialchars($ad['title']); ?></div>
                                    <div class="ad-price">Rp <?php echo number_format($ad['price'], 0, ',', '.'); ?></div>
                                    <div class="ad-location">
                                        <i class="bi bi-geo-alt"></i> <?php echo htmlspecialchars($ad['location']); ?>
                                    </div>
                                    <div class="ad-category">
                                        <i class="<?php echo htmlspecialchars($ad['category_icon']); ?>"></i> 
                                        <?php echo htmlspecialchars($ad['category_name']); ?>
                                    </div>
                                    <div class="ad-date mt-2">
                                        <i class="bi bi-clock"></i> 
                                        <?php echo date('d M Y', strtotime($ad['created_at'])); ?>
                                        <span class="ms-2">
                                            <i class="bi bi-eye"></i> <?php echo number_format($ad['views'] ?? 0); ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <nav aria-label="Page navigation">
                        <ul class="pagination">
                            <?php if ($page > 1): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=<?php echo $page - 1; ?>">Previous</a>
                                </li>
                            <?php endif; ?>
                            
                            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                <?php if ($i == $page): ?>
                                    <li class="page-item active">
                                        <span class="page-link"><?php echo $i; ?></span>
                                    </li>
                                <?php else: ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo $i; ?>"><?php echo $i; ?></a>
                                    </li>
                                <?php endif; ?>
                            <?php endfor; ?>
                            
                            <?php if ($page < $total_pages): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=<?php echo $page + 1; ?>">Next</a>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </nav>
                <?php endif; ?>
                
            <?php else: ?>
                <div class="no-ads">
                    <i class="bi bi-inbox"></i>
                    <h4>Belum ada iklan</h4>
                    <p>Anda belum memasang iklan apa pun. Mulai jual barang Anda sekarang!</p>
                    <a href="post-ads.php" class="btn btn-primary mt-3">
                        <i class="bi bi-plus-circle"></i> Pasang Iklan Pertama
                    </a>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <!-- Floating Action Button -->
    <a href="post-ads.php" class="floating-btn">
        <i class="bi bi-plus"></i>
    </a>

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
        function editAd(adId) {
            // Redirect to edit page or open edit modal
            window.location.href = `edit-ad.php?id=${adId}`;
        }
        
        function deleteAd(adId) {
            if (confirm('Apakah Anda yakin ingin menghapus iklan ini?')) {
                // Show loading state
                event.target.disabled = true;
                event.target.innerHTML = '<i class="bi bi-hourglass-split"></i>';
                
                // Send delete request
                fetch(`delete-ad.php?id=${adId}`, {
                    method: 'DELETE',
                    headers: {
                        'Content-Type': 'application/json'
                    }
                })
                .then(response => {
                    if (!response.ok) {
                        return response.json().then(data => {
                            throw new Error(data.message || 'Gagal menghapus iklan');
                        });
                    }
                    return response.json();
                })
                .then(data => {
                    if (data.success) {
                        // Remove the ad card with animation
                        const adCard = event.target.closest('.col-lg-3, .col-md-4, .col-sm-6');
                        adCard.style.transition = 'all 0.3s ease';
                        adCard.style.opacity = '0';
                        adCard.style.transform = 'scale(0.8)';
                        
                        setTimeout(() => {
                            adCard.remove();
                            
                            // Update statistics
                            updateStatistics();
                            
                            // Check if no ads left
                            const remainingAds = document.querySelectorAll('#adsContainer > div');
                            if (remainingAds.length === 0) {
                                location.reload(); // Reload to show "no ads" message
                            }
                        }, 300);
                        
                        // Show success message
                        showToast(data.message, 'success');
                    } else {
                        throw new Error(data.message || 'Gagal menghapus iklan');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    showToast(error.message, 'error');
                    
                    // Restore button state
                    event.target.disabled = false;
                    event.target.innerHTML = '<i class="bi bi-trash"></i>';
                });
            }
        }
        
        function updateStatistics() {
            // Update total ads count
            const totalAdsElement = document.querySelector('.stats-number');
            if (totalAdsElement) {
                const currentTotal = parseInt(totalAdsElement.textContent);
                const newTotal = Math.max(0, currentTotal - 1);
                totalAdsElement.textContent = newTotal;
            }
            
            // Update active ads count (same as total since all are active)
            const activeAdsElements = document.querySelectorAll('.stats-number');
            if (activeAdsElements.length >= 2) {
                const currentActive = parseInt(activeAdsElements[1].textContent);
                const newActive = Math.max(0, currentActive - 1);
                activeAdsElements[1].textContent = newActive;
            }
        }
        
        function showToast(message, type = 'info') {
            // Create toast element
            const toast = document.createElement('div');
            toast.className = `alert alert-${type === 'success' ? 'success' : 'danger'} position-fixed`;
            toast.style.cssText = 'top: 20px; right: 20px; z-index: 9999; min-width: 300px;';
            toast.innerHTML = `
                <div class="d-flex align-items-center">
                    <i class="bi bi-${type === 'success' ? 'check-circle' : 'exclamation-triangle'} me-2"></i>
                    ${message}
                </div>
            `;
            
            document.body.appendChild(toast);
            
            // Auto remove after 3 seconds
            setTimeout(() => {
                toast.style.transition = 'opacity 0.3s ease';
                toast.style.opacity = '0';
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        }
        
        function toggleView() {
            // Toggle between grid and list view
            const container = document.getElementById('adsContainer');
            container.classList.toggle('row');
            container.classList.toggle('list-group');
        }
    </script>
</body>
</html>
