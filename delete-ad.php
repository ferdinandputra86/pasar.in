<?php
require_once 'config.php';

// Redirect if user is not logged in
if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// Only allow DELETE requests
if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// Get ad ID from URL
$ad_id = (int)($_GET['id'] ?? 0);
$user_id = $_SESSION['user_id'];

if ($ad_id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid ad ID']);
    exit;
}

try {
    $database = new Database();
    $conn = $database->getConnection();
    
    // First, verify that this ad belongs to the current user
    $stmt = $conn->prepare("SELECT user_id FROM ads WHERE id = ?");
    $stmt->execute([$ad_id]);
    $ad = $stmt->fetch();
    
    if (!$ad) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Iklan tidak ditemukan']);
        exit;
    }
    
    if ($ad['user_id'] != $user_id) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Anda tidak memiliki izin untuk menghapus iklan ini']);
        exit;
    }
    
    // Get images to delete from filesystem
    $stmt = $conn->prepare("SELECT image_path FROM ad_images WHERE ad_id = ?");
    $stmt->execute([$ad_id]);
    $images = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    // Start transaction
    $conn->beginTransaction();
    
    try {
        // Delete ad images from database
        $stmt = $conn->prepare("DELETE FROM ad_images WHERE ad_id = ?");
        $stmt->execute([$ad_id]);
        
        // Delete the ad from database
        $stmt = $conn->prepare("DELETE FROM ads WHERE id = ?");
        $stmt->execute([$ad_id]);
        
        // Commit transaction
        $conn->commit();
        
        // Delete image files from filesystem
        foreach ($images as $image_path) {
            if (file_exists($image_path) && is_file($image_path)) {
                unlink($image_path);
            }
        }
        
        // Log successful deletion
        error_log("Ad deleted successfully: ID {$ad_id} by user {$user_id}");
        
        echo json_encode(['success' => true, 'message' => 'Iklan berhasil dihapus']);
        
    } catch (Exception $e) {
        // Rollback transaction on error
        $conn->rollback();
        throw $e;
    }
    
} catch (PDOException $e) {
    error_log("Error deleting ad: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan server. Silakan coba lagi.']);
}
?>
