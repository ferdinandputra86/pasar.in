<?php
require_once 'config.php';

// Get search query
$search = cleanInput($_GET['search'] ?? '');
$category_id = (int)($_GET['category'] ?? 0);
$location = cleanInput($_GET['location'] ?? '');

// Pagination
$page = (int)($_GET['page'] ?? 1);
$limit = 12;
$offset = ($page - 1) * $limit;

// Build WHERE clause
$where_conditions = [];
$params = [];

if (!empty($search)) {
    $where_conditions[] = "(a.title LIKE ? OR a.description LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($category_id > 0) {
    $where_conditions[] = "a.category_id = ?";
    $params[] = $category_id;
}

if (!empty($location)) {
    $where_conditions[] = "a.location LIKE ?";
    $params[] = "%$location%";
}

$where_clause = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";

// Get categories for filter
$categories = [];
try {
    $database = new Database();
    $conn = $database->getConnection();
    $stmt = $conn->query("SELECT * FROM categories ORDER BY name");
    $categories = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Error getting categories: " . $e->getMessage());
}

// Get locations for filter
$locations = [];
try {
    $database = new Database();
    $conn = $database->getConnection();
    $stmt = $conn->query("SELECT DISTINCT location FROM ads WHERE location IS NOT NULL AND location != '' ORDER BY location");
    $locations = $stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    error_log("Error getting locations: " . $e->getMessage());
}

// Get ads with pagination
$ads = [];
$total_ads = 0;
$total_pages = 0;

try {
    $database = new Database();
    $conn = $database->getConnection();
    
    // Count total ads
    $count_sql = "SELECT COUNT(*) as total FROM ads a $where_clause";
    $stmt = $conn->prepare($count_sql);
    $stmt->execute($params);
    $total_ads = $stmt->fetch()['total'];
    $total_pages = ceil($total_ads / $limit);
    
    // Get ads with images
    $sql = "SELECT a.*, c.name as category_name, c.icon as category_icon,
            GROUP_CONCAT(ai.image_path) as images
            FROM ads a 
            LEFT JOIN categories c ON a.category_id = c.id 
            LEFT JOIN ad_images ai ON a.id = ai.ad_id 
            $where_clause 
            GROUP BY a.id 
            ORDER BY a.created_at DESC 
            LIMIT ? OFFSET ?";
    
    $final_params = array_merge($params, [$limit, $offset]);
    $stmt = $conn->prepare($sql);
    $stmt->execute($final_params);
    $ads = $stmt->fetchAll();
    
} catch (Exception $e) {
    error_log("Error getting ads: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>pasar.in - Jual Beli Online Terpercaya</title>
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
        
        .btn-primary-custom {
            background-color: var(--secondary-color);
            border: none;
            color: var(--primary-color);
            font-weight: 600;
        }
        
        .btn-primary-custom:hover {
            background-color: #00b894;
            color: var(--primary-color);
        }
        
        .category-card {
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            padding: 20px;
            text-align: center;
            transition: all 0.3s ease;
            cursor: pointer;
            background: white;
        }
        
        .category-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            border-color: var(--secondary-color);
        }
        
        .category-icon {
            font-size: 2.5rem;
            color: var(--secondary-color);
            margin-bottom: 10px;
        }
        
        .ad-card {
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            overflow: hidden;
            transition: all 0.3s ease;
            background: white;
        }
        
        .ad-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.15);
        }
        
        .ad-image {
            height: 200px;
            object-fit: cover;
            width: 100%;
        }
        
        .ad-price {
            font-size: 1.2rem;
            font-weight: bold;
            color: var(--accent-color);
        }
        
        .ad-location {
            color: #666;
            font-size: 0.9rem;
        }
        
        .search-section {
            background: linear-gradient(135deg, var(--primary-color), #004a52);
            color: white;
            padding: 60px 0;
        }
        
        .search-box {
            display: flex;
            background: white;
            border-radius: 50px;
            overflow: hidden;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        
        .search-input {
            border: none;
            padding: 15px 20px;
            font-size: 1rem;
            flex: 1;
            outline: none;
        }
        
        .search-btn {
            background: var(--secondary-color);
            border: none;
            border-radius: 0 50px 50px 0;
            padding: 15px 30px;
            color: var(--primary-color);
            font-weight: 600;
            cursor: pointer;
        }
        
        .ad-card {
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            overflow: hidden;
            transition: all 0.3s ease;
            height: 100%;
            background: white;
        }
        
        .ad-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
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
        
        .ad-price {
            font-size: 1.2rem;
            font-weight: bold;
            color: var(--primary-color);
        }
        
        .ad-location {
            font-size: 0.9rem;
            color: #666;
        }
        
        .ad-title {
            font-weight: 600;
            color: var(--primary-color);
            margin-bottom: 8px;
            height: 48px;
            overflow: hidden;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            line-clamp: 2;
            box-orient: vertical;
        }
        
        .no-results {
            text-align: center;
            padding: 60px 20px;
            color: #666;
        }
        
        .pagination {
            justify-content: center;
        }
        
        .page-link {
            color: var(--primary-color);
            border-color: #e0e0e0;
        }
        
        .page-link:hover {
            color: var(--secondary-color);
            background-color: #f8f9fa;
        }
        
        .page-item.active .page-link {
            background-color: var(--secondary-color);
            border-color: var(--secondary-color);
            color: var(--primary-color);
        }
        
        .footer {
            background-color: var(--primary-color);
            color: white;
            padding: 40px 0 20px;
            margin-top: 60px;
        }
        
        .location-badge {
            background-color: #f0f0f0;
            padding: 5px 10px;
            border-radius: 15px;
            font-size: 0.8rem;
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
                        <a class="nav-link" href="post-ads.php"><i class="bi bi-plus-circle"></i> Iklankan</a>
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

    <!-- Search Section -->
    <section class="search-section">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-10">
                    <h1 class="text-center mb-4">Temukan apa yang Anda cari</h1>
                    <form method="GET" action="index.php">
                        <div class="search-box">
                            <input type="text" class="search-input" name="search" placeholder="Cari barang, jasa, atau lowongan..." value="<?php echo htmlspecialchars($search); ?>">
                            <button type="submit" class="search-btn">
                                <i class="bi bi-search"></i> Cari
                            </button>
                        </div>
                        <div class="row">
                            <div class="col-md-4">
                                <select class="form-select" name="category">
                                    <option value="">Semua Kategori</option>
                                    <?php foreach ($categories as $category): ?>
                                        <option value="<?php echo $category['id']; ?>" <?php echo ($category_id == $category['id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($category['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <select class="form-select" name="location">
                                    <option value="">Semua Lokasi</option>
                                    <?php foreach ($locations as $loc): ?>
                                        <option value="<?php echo htmlspecialchars($loc); ?>" <?php echo ($location == $loc) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($loc); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <button type="submit" class="btn btn-primary-custom w-100">Filter</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>

    <!-- Categories Section -->
    <section class="py-5">
        <div class="container">
            <h2 class="mb-4">Kategori Populer</h2>
            <div class="row">
                <?php foreach ($categories as $category): ?>
                    <div class="col-md-2 col-sm-4 col-6 mb-3">
                        <a href="index.php?category=<?php echo $category['id']; ?>" class="text-decoration-none">
                            <div class="category-card">
                                <div class="category-icon">
                                    <i class="<?php echo htmlspecialchars($category['icon']); ?>"></i>
                                </div>
                                <h6 class="text-dark"><?php echo htmlspecialchars($category['name']); ?></h6>
                            </div>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- Ads Section -->
    <section class="py-5 bg-light">
        <div class="container">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2>Iklan Terbaru <?php echo !empty($search) ? "- Hasil Pencarian: " . htmlspecialchars($search) : ""; ?></h2>
                <span class="text-muted"><?php echo $total_ads; ?> iklan ditemukan</span>
            </div>
            
            <?php if (!empty($ads)): ?>
                <div class="row">
                    <?php foreach ($ads as $ad): ?>
                        <div class="col-lg-3 col-md-4 col-sm-6 mb-4">
                            <a href="detail.php?id=<?php echo $ad['id']; ?>" class="text-decoration-none">
                                <div class="ad-card">
                                    <?php 
                                    $images = explode(',', $ad['images']);
                                    $first_image = !empty($images[0]) ? $images[0] : '';
                                    ?>
                                    <div class="ad-image">
                                        <?php if ($first_image && file_exists($first_image)): ?>
                                            <img src="<?php echo htmlspecialchars($first_image); ?>" alt="<?php echo htmlspecialchars($ad['title']); ?>" class="w-100 h-100" style="object-fit: cover;">
                                        <?php else: ?>
                                            <i class="bi bi-image" style="font-size: 3rem;"></i>
                                        <?php endif; ?>
                                    </div>
                                    <div class="p-3">
                                        <div class="ad-title"><?php echo htmlspecialchars($ad['title']); ?></div>
                                        <div class="ad-price">Rp <?php echo number_format($ad['price'], 0, ',', '.'); ?></div>
                                        <div class="ad-location">
                                            <i class="bi bi-geo-alt"></i> <?php echo htmlspecialchars($ad['location']); ?>
                                        </div>
                                        <div class="mt-2">
                                            <small class="text-muted">
                                                <i class="<?php echo htmlspecialchars($ad['category_icon']); ?>"></i> 
                                                <?php echo htmlspecialchars($ad['category_name']); ?>
                                            </small>
                                        </div>
                                    </div>
                                </div>
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <nav aria-label="Page navigation">
                        <ul class="pagination">
                            <?php if ($page > 1): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>">Previous</a>
                                </li>
                            <?php endif; ?>
                            
                            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                <?php if ($i == $page): ?>
                                    <li class="page-item active">
                                        <span class="page-link"><?php echo $i; ?></span>
                                    </li>
                                <?php else: ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>"><?php echo $i; ?></a>
                                    </li>
                                <?php endif; ?>
                            <?php endfor; ?>
                            
                            <?php if ($page < $total_pages): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>">Next</a>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </nav>
                <?php endif; ?>
                
            <?php else: ?>
                <div class="no-results">
                    <i class="bi bi-search" style="font-size: 4rem; color: #ddd;"></i>
                    <h3 class="mt-3">Tidak ada iklan ditemukan</h3>
                    <p>Coba ubah kata kunci atau filter pencarian Anda</p>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Location Based Section -->
    <section class="py-5">
        <div class="container">
            <h2 class="mb-4">Jelajahi berdasarkan lokasi</h2>
            <div class="row">
                <?php
                // Get location statistics
                $location_stats = [];
                try {
                    $database = new Database();
                    $conn = $database->getConnection();
                    $stmt = $conn->query("SELECT location, COUNT(*) as ad_count FROM ads WHERE location IS NOT NULL AND location != '' GROUP BY location ORDER BY ad_count DESC LIMIT 8");
                    $location_stats = $stmt->fetchAll();
                } catch (Exception $e) {
                    error_log("Error getting location stats: " . $e->getMessage());
                }
                
                foreach ($location_stats as $stat):
                ?>
                    <div class="col-md-3 mb-3">
                        <a href="index.php?location=<?php echo urlencode($stat['location']); ?>" class="text-decoration-none">
                            <div class="card border-0 shadow-sm h-100">
                                <div class="card-body text-center">
                                    <i class="bi bi-geo-alt-fill text-primary fs-3 mb-2"></i>
                                    <h6 class="text-dark"><?php echo htmlspecialchars($stat['location']); ?></h6>
                                    <small class="text-muted"><?php echo number_format($stat['ad_count']); ?> iklan</small>
                                </div>
                            </div>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="footer">
        <div class="container">
            <div class="row">
                <div class="col-lg-4 mb-4">
                    <h5>Tentang pasar.in</h5>
                    <p>Platform jual beli online terpercaya di Indonesia. Mudah, cepat, dan aman untuk bertransaksi.</p>
                    <div class="mt-3">
                        <a href="#" class="text-white me-3"><i class="bi bi-facebook fs-5"></i></a>
                        <a href="#" class="text-white me-3"><i class="bi bi-twitter fs-5"></i></a>
                        <a href="#" class="text-white me-3"><i class="bi bi-instagram fs-5"></i></a>
                        <a href="#" class="text-white"><i class="bi bi-youtube fs-5"></i></a>
                    </div>
                </div>
                <div class="col-lg-2 col-md-6 mb-4">
                    <h5>Kategori</h5>
                    <ul class="list-unstyled">
                        <li class="mb-2"><a href="#" class="text-white text-decoration-none">Mobil</a></li>
                        <li class="mb-2"><a href="#" class="text-white text-decoration-none">Motor</a></li>
                        <li class="mb-2"><a href="#" class="text-white text-decoration-none">Properti</a></li>
                        <li class="mb-2"><a href="#" class="text-white text-decoration-none">Elektronik</a></li>
                    </ul>
                </div>
                <div class="col-lg-2 col-md-6 mb-4">
                    <h5>Layanan</h5>
                    <ul class="list-unstyled">
                        <li class="mb-2"><a href="#" class="text-white text-decoration-none">Bantuan</a></li>
                        <li class="mb-2"><a href="#" class="text-white text-decoration-none">Keamanan</a></li>
                        <li class="mb-2"><a href="#" class="text-white text-decoration-none">Blog</a></li>
                        <li class="mb-2"><a href="#" class="text-white text-decoration-none">Karir</a></li>
                    </ul>
                </div>
                <div class="col-lg-4 mb-4">
                    <h5>Unduh Aplikasi Mobile</h5>
                    <p>Dapatkan pengalaman terbaik dengan aplikasi mobile kami</p>
                    <div class="d-flex gap-2">
                        <button class="btn btn-outline-light">
                            <i class="bi bi-apple"></i> App Store
                        </button>
                        <button class="btn btn-outline-light">
                            <i class="bi bi-google-play"></i> Google Play
                        </button>
                    </div>
                </div>
            </div>
            <hr class="bg-white">
            <div class="text-center">
                <small>&copy; 2024 pasar.in. Hak Cipta Dilindungi.</small>
            </div>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Basic JavaScript functionality
        document.addEventListener('DOMContentLoaded', function() {
            // Category card clicks
            const categoryCards = document.querySelectorAll('.category-card');
            categoryCards.forEach(card => {
                card.addEventListener('click', function() {
                    const categoryName = this.querySelector('h6').textContent;
                    console.log('Kategori dipilih:', categoryName);
                    // Redirect to category page
                    // window.location.href = 'category.php?name=' + encodeURIComponent(categoryName);
                });
            });

            // Ad card clicks
            const adCards = document.querySelectorAll('.ad-card');
            adCards.forEach(card => {
                card.addEventListener('click', function() {
                    console.log('Iklan diklik');
                    // Redirect to ad detail page
                    // window.location.href = 'ad-detail.php?id=' + adId;
                });
            });

            // Search functionality
            const searchInput = document.querySelector('.search-input');
            const searchBtn = document.querySelector('.search-btn');
            
            searchBtn.addEventListener('click', function() {
                const query = searchInput.value.trim();
                if (query) {
                    console.log('Mencari:', query);
                    // Redirect to search results
                    // window.location.href = 'search.php?q=' + encodeURIComponent(query);
                }
            });

            searchInput.addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    searchBtn.click();
                }
            });
        });
    </script>
</body>
</html>
