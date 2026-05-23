<?php
require_once '../config.php';
requireLogin();

header('Content-Type: application/json');

try {
    if (!isset($_FILES['image'])) {
        throw new Exception('未選擇圖片');
    }
    
    $file = $_FILES['image'];
    
    // 驗證上傳錯誤
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('圖片上傳失敗');
    }
    
    // 驗證檔案類型
    $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime_type = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    
    if (!in_array($mime_type, $allowed_types)) {
        throw new Exception('不支援的圖片格式，請上傳 JPG、PNG、GIF 或 WebP');
    }
    
    // 驗證檔案大小（最大 5MB）
    if ($file['size'] > 5 * 1024 * 1024) {
        throw new Exception('圖片大小不能超過 5MB');
    }
    
    // 生成唯一檔名
    $extension = match($mime_type) {
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        default => 'jpg'
    };
    
    $filename = uniqid('img_') . '_' . time() . '.' . $extension;
    $upload_dir = '../assets/images/';
    
    // 確保上傳目錄存在
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    
    $target_path = $upload_dir . $filename;
    
    // 移動上傳的檔案
    if (!move_uploaded_file($file['tmp_name'], $target_path)) {
        throw new Exception('儲存圖片失敗');
    }
    
    // 圖片優化（可選）
    optimizeImage($target_path, $mime_type);
    
    echo json_encode([
        'success' => true,
        'filename' => $filename,
        'url' => '/assets/images/' . $filename,
        'message' => '圖片上傳成功'
    ]);
    
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}

/**
 * 優化圖片（壓縮、調整尺寸）
 */
function optimizeImage($path, $mime_type) {
    $max_width = 1920;
    $max_height = 1080;
    $quality = 85;
    
    // 根據 MIME 類型建立圖片資源
    $image = match($mime_type) {
        'image/jpeg' => imagecreatefromjpeg($path),
        'image/png' => imagecreatefrompng($path),
        'image/gif' => imagecreatefromgif($path),
        'image/webp' => imagecreatefromwebp($path),
        default => null
    };
    
    if (!$image) return;
    
    $width = imagesx($image);
    $height = imagesy($image);
    
    // 計算新尺寸
    if ($width > $max_width || $height > $max_height) {
        $ratio = min($max_width / $width, $max_height / $height);
        $new_width = round($width * $ratio);
        $new_height = round($height * $ratio);
        
        // 建立新圖片
        $new_image = imagecreatetruecolor($new_width, $new_height);
        
        // 保持透明度（PNG/GIF）
        if ($mime_type === 'image/png' || $mime_type === 'image/gif') {
            imagealphablending($new_image, false);
            imagesavealpha($new_image, true);
            $transparent = imagecolorallocatealpha($new_image, 255, 255, 255, 127);
            imagefilledrectangle($new_image, 0, 0, $new_width, $new_height, $transparent);
        }
        
        // 重新取樣
        imagecopyresampled($new_image, $image, 0, 0, 0, 0, $new_width, $new_height, $width, $height);
        
        // 儲存優化後的圖片
        match($mime_type) {
            'image/jpeg' => imagejpeg($new_image, $path, $quality),
            'image/png' => imagepng($new_image, $path, 9),
            'image/gif' => imagegif($new_image, $path),
            'image/webp' => imagewebp($new_image, $path, $quality),
            default => null
        };
        
        imagedestroy($new_image);
    }
    
    imagedestroy($image);
}
