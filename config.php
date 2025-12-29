<?php
/**
 * Database Configuration File
 * OLX Clone Project
 */

// Database connection settings
define('DB_HOST', 'localhost');
define('DB_NAME', 'kf_olx');
define('DB_USER', 'root');
define('DB_PASS', '');

// Application settings
define('APP_NAME', 'pasar.in');
define('APP_URL', 'http://localhost/OLX_CLONE');
define('UPLOAD_PATH', 'uploads/');
define('MAX_FILE_SIZE', 5242880); // 5MB in bytes

// Security settings
define('HASH_ALGO', PASSWORD_DEFAULT);
define('SESSION_NAME', 'olx_clone_session');

// Error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Start session
session_name(SESSION_NAME);
session_start();

/**
 * Database Connection Class using PDO
 */
class Database {
    private $host = DB_HOST;
    private $db_name = DB_NAME;
    private $username = DB_USER;
    private $password = DB_PASS;
    private $conn;

    /**
     * Create database connection
     * @return PDO
     */
    public function getConnection() {
        $this->conn = null;

        try {
            $dsn = "mysql:host=" . $this->host . ";dbname=" . $this->db_name . ";charset=utf8mb4";
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4"
            ];

            $this->conn = new PDO($dsn, $this->username, $this->password, $options);
        } catch(PDOException $exception) {
            echo "Connection error: " . $exception->getMessage();
        }

        return $this->conn;
    }
}

/**
 * Base Model Class
 */
class BaseModel {
    protected $conn;
    protected $table;

    public function __construct() {
        $database = new Database();
        $this->conn = $database->getConnection();
    }

    /**
     * Get all records
     * @param array $conditions
     * @param string $orderBy
     * @param int $limit
     * @return array
     */
    public function getAll($conditions = [], $orderBy = '', $limit = 0) {
        $sql = "SELECT * FROM {$this->table}";
        $params = [];

        if (!empty($conditions)) {
            $whereClauses = [];
            foreach ($conditions as $key => $value) {
                $whereClauses[] = "$key = :$key";
                $params[":$key"] = $value;
            }
            $sql .= " WHERE " . implode(' AND ', $whereClauses);
        }

        if (!empty($orderBy)) {
            $sql .= " ORDER BY $orderBy";
        }

        if ($limit > 0) {
            $sql .= " LIMIT $limit";
        }

        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Get single record by ID
     * @param int $id
     * @return array|null
     */
    public function getById($id) {
        $sql = "SELECT * FROM {$this->table} WHERE id = :id";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    /**
     * Create new record
     * @param array $data
     * @return int
     */
    public function create($data) {
        $columns = implode(', ', array_keys($data));
        $placeholders = ':' . implode(', :', array_keys($data));
        
        $sql = "INSERT INTO {$this->table} ($columns) VALUES ($placeholders)";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute($data);
        
        return $this->conn->lastInsertId();
    }

    /**
     * Update record
     * @param int $id
     * @param array $data
     * @return bool
     */
    public function update($id, $data) {
        $setClauses = [];
        $params = [':id' => $id];

        foreach ($data as $key => $value) {
            $setClauses[] = "$key = :$key";
            $params[":$key"] = $value;
        }

        $sql = "UPDATE {$this->table} SET " . implode(', ', $setClauses) . " WHERE id = :id";
        $stmt = $this->conn->prepare($sql);
        
        return $stmt->execute($params);
    }

    /**
     * Delete record
     * @param int $id
     * @return bool
     */
    public function delete($id) {
        $sql = "DELETE FROM {$this->table} WHERE id = :id";
        $stmt = $this->conn->prepare($sql);
        return $stmt->execute([':id' => $id]);
    }

    /**
     * Count records
     * @param array $conditions
     * @return int
     */
    public function count($conditions = []) {
        $sql = "SELECT COUNT(*) as count FROM {$this->table}";
        $params = [];

        if (!empty($conditions)) {
            $whereClauses = [];
            foreach ($conditions as $key => $value) {
                $whereClauses[] = "$key = :$key";
                $params[":$key"] = $value;
            }
            $sql .= " WHERE " . implode(' AND ', $whereClauses);
        }

        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        $result = $stmt->fetch();
        return $result['count'];
    }
}

/**
 * User Model
 */
class User extends BaseModel {
    protected $table = 'users';

    /**
     * Register new user
     * @param string $name
     * @param string $email
     * @param string $password (should be already hashed)
     * @return int|bool
     */
    public function register($name, $email, $password) {
        // Check if email already exists
        if ($this->getByEmail($email)) {
            return false;
        }

        // Password should already be hashed in register.php
        // No additional hashing here to avoid double hashing
        $data = [
            'name' => $name,
            'email' => $email,
            'password' => $password
        ];

        return $this->create($data);
    }

    /**
     * Login user
     * @param string $email
     * @param string $password
     * @return array|bool
     */
    public function login($email, $password) {
        $user = $this->getByEmail($email);
        
        if ($user && password_verify($password, $user['password'])) {
            // Remove password from session
            unset($user['password']);
            return $user;
        }

        return false;
    }

    /**
     * Get user by email
     * @param string $email
     * @return array|null
     */
    public function getByEmail($email) {
        $sql = "SELECT * FROM {$this->table} WHERE email = :email";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':email' => $email]);
        return $stmt->fetch();
    }

    /**
     * Update user profile
     * @param int $id
     * @param array $data
     * @return bool
     */
    public function updateProfile($id, $data) {
        // Remove password from data if present (handle separately)
        if (isset($data['password'])) {
            $data['password'] = password_hash($data['password'], HASH_ALGO);
        }

        return $this->update($id, $data);
    }
}

/**
 * Category Model
 */
class Category extends BaseModel {
    protected $table = 'categories';

    /**
     * Get all categories ordered by name
     * @return array
     */
    public function getAllCategories() {
        return $this->getAll([], 'name ASC');
    }

    /**
     * Get category by name
     * @param string $name
     * @return array|null
     */
    public function getByName($name) {
        $sql = "SELECT * FROM {$this->table} WHERE name = :name";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':name' => $name]);
        return $stmt->fetch();
    }
}

/**
 * Ad Model
 */
class Ad extends BaseModel {
    protected $table = 'ads';

    /**
     * Create new ad
     * @param array $data
     * @return int
     */
    public function createAd($data) {
        return $this->create($data);
    }

    /**
     * Get ads with user and category info
     * @param array $conditions
     * @param string $orderBy
     * @param int $limit
     * @return array
     */
    public function getAdsWithDetails($conditions = [], $orderBy = 'ads.created_at DESC', $limit = 0) {
        $sql = "SELECT ads.*, users.name as user_name, categories.name as category_name, categories.icon as category_icon 
                FROM {$this->table} 
                JOIN users ON ads.user_id = users.id 
                JOIN categories ON ads.category_id = categories.id";
        
        $params = [];

        if (!empty($conditions)) {
            $whereClauses = [];
            foreach ($conditions as $key => $value) {
                if (strpos($key, '.') !== false) {
                    $whereClauses[] = "$key = :$key";
                } else {
                    $whereClauses[] = "ads.$key = :$key";
                }
                $params[":$key"] = $value;
            }
            $sql .= " WHERE " . implode(' AND ', $whereClauses);
        }

        $sql .= " ORDER BY $orderBy";

        if ($limit > 0) {
            $sql .= " LIMIT $limit";
        }

        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Get single ad with details
     * @param int $id
     * @return array|null
     */
    public function getAdWithDetails($id) {
        $sql = "SELECT ads.*, users.name as user_name, users.email as user_email, 
                       categories.name as category_name, categories.icon as category_icon 
                FROM {$this->table} 
                JOIN users ON ads.user_id = users.id 
                JOIN categories ON ads.category_id = categories.id 
                WHERE ads.id = :id";
        
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    /**
     * Search ads
     * @param string $query
     * @param int $categoryId
     * @param string $location
     * @param int $limit
     * @return array
     */
    public function searchAds($query = '', $categoryId = 0, $location = '', $limit = 20) {
        $sql = "SELECT ads.*, users.name as user_name, categories.name as category_name 
                FROM {$this->table} 
                JOIN users ON ads.user_id = users.id 
                JOIN categories ON ads.category_id = categories.id 
                WHERE 1=1";
        
        $params = [];

        if (!empty($query)) {
            $sql .= " AND (ads.title LIKE :query OR ads.description LIKE :query)";
            $params[':query'] = "%$query%";
        }

        if ($categoryId > 0) {
            $sql .= " AND ads.category_id = :category_id";
            $params[':category_id'] = $categoryId;
        }

        if (!empty($location)) {
            $sql .= " AND ads.location LIKE :location";
            $params[':location'] = "%$location%";
        }

        $sql .= " ORDER BY ads.created_at DESC LIMIT $limit";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Get ads by user
     * @param int $userId
     * @return array
     */
    public function getAdsByUser($userId) {
        return $this->getAdsWithDetails(['user_id' => $userId], 'created_at DESC');
    }
}

/**
 * Ad Image Model
 */
class AdImage extends BaseModel {
    protected $table = 'ad_images';

    /**
     * Add images for ad
     * @param int $adId
     * @param array $imagePaths
     * @return bool
     */
    public function addAdImages($adId, $imagePaths) {
        $success = true;
        
        foreach ($imagePaths as $imagePath) {
            $data = [
                'ad_id' => $adId,
                'image_path' => $imagePath
            ];
            
            if (!$this->create($data)) {
                $success = false;
            }
        }
        
        return $success;
    }

    /**
     * Get images for ad
     * @param int $adId
     * @return array
     */
    public function getAdImages($adId) {
        return $this->getAll(['ad_id' => $adId], 'id ASC');
    }

    /**
     * Delete all images for ad
     * @param int $adId
     * @return bool
     */
    public function deleteAdImages($adId) {
        $sql = "DELETE FROM {$this->table} WHERE ad_id = :ad_id";
        $stmt = $this->conn->prepare($sql);
        return $stmt->execute([':ad_id' => $adId]);
    }
}

/**
 * Helper Functions
 */

/**
 * Check if user is logged in
 * @return bool
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

/**
 * Get current user
 * @return array|null
 */
function getCurrentUser() {
    if (isLoggedIn()) {
        $user = new User();
        return $user->getById($_SESSION['user_id']);
    }
    return null;
}

/**
 * Redirect to URL
 * @param string $url
 */
function redirect($url) {
    header("Location: $url");
    exit;
}

/**
 * Clean input data
 * @param string $data
 * @return string
 */
function cleanInput($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

/**
 * Validate email
 * @param string $email
 * @return bool
 */
function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Format price to Indonesian Rupiah
 * @param float $price
 * @return string
 */
function formatPrice($price) {
    return 'Rp ' . number_format($price, 0, ',', '.');
}

/**
 * Format date to Indonesian format
 * @param string $date
 * @return string
 */
function formatDate($date) {
    return date('d M Y, H:i', strtotime($date));
}

/**
 * Get time ago string
 * @param string $date
 * @return string
 */
function timeAgo($date) {
    $timestamp = strtotime($date);
    $currentTimestamp = time();
    $difference = $currentTimestamp - $timestamp;

    if ($difference < 60) {
        return 'Baru saja';
    } elseif ($difference < 3600) {
        return floor($difference / 60) . ' menit yang lalu';
    } elseif ($difference < 86400) {
        return floor($difference / 3600) . ' jam yang lalu';
    } elseif ($difference < 604800) {
        return floor($difference / 86400) . ' hari yang lalu';
    } elseif ($difference < 2592000) {
        return floor($difference / 604800) . ' minggu yang lalu';
    } else {
        return date('d M Y', $timestamp);
    }
}

/**
 * Create uploads directory if not exists
 */
function createUploadsDirectory() {
    if (!file_exists(UPLOAD_PATH)) {
        mkdir(UPLOAD_PATH, 0777, true);
    }
}

// Initialize upload directory
createUploadsDirectory();

?>
