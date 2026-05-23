<?php
require_once '../config.php';
requireRole('coach');
require_once '../includes/header.php';

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = trim($_POST['name']);
    $name_en = trim($_POST['name_en'] ?? '');
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone'] ?? '');
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'] ?? '';
    $bio = trim($_POST['bio']);
    $specialty = trim($_POST['specialty']);
    $achievements = trim($_POST['achievements'] ?? '');
    $certifications = trim($_POST['certifications'] ?? '');
    $years_experience = intval($_POST['years_experience'] ?? 0);
    $highest_education = trim($_POST['highest_education'] ?? '');
    
    // 社群平台
    $social_media = json_encode([
        'facebook' => trim($_POST['social_facebook'] ?? ''),
        'instagram' => trim($_POST['social_instagram'] ?? ''),
        'youtube' => trim($_POST['social_youtube'] ?? ''),
        'line' => trim($_POST['social_line'] ?? '')
    ]);
    
    // 密碼確認
    if (!empty($new_password) && $new_password !== $confirm_password) {
        $error = '兩次密碼輸入不一致';
    } else {
        try {
            $avatar_path = handleImageUpload('avatar', 'avatar_' . $_SESSION['user_id']);

            $sql = "UPDATE users SET name = ?, name_en = ?, email = ?, phone = ?, highest_education = ?, social_media = ?";
            $params = [$name, $name_en, $email, $phone, $highest_education, $social_media];
            if ($avatar_path) { $sql .= ", avatar = ?"; $params[] = $avatar_path; }
            if (!empty($new_password)) { $sql .= ", password = ?"; $params[] = password_hash($new_password, PASSWORD_DEFAULT); }
            $sql .= " WHERE id = ?";
            $params[] = $_SESSION['user_id'];
            $pdo->prepare($sql)->execute($params);

            // 處理證照圖片上傳
            $cert_image_path = handleImageUpload('certification_image', 'cert_' . $_SESSION['user_id']);

            // 取得現有證照圖片
            $existing_cert_images = [];
            $stmt = $pdo->prepare("SELECT certification_images FROM coach_profiles WHERE user_id = ?");
            $stmt->execute([$_SESSION['user_id']]);
            $row = $stmt->fetch();
            if ($row && $row['certification_images']) {
                $existing_cert_images = json_decode($row['certification_images'], true) ?: [];
            }
            if ($cert_image_path) {
                $existing_cert_images[] = $cert_image_path;
            }
            $cert_images_json = json_encode($existing_cert_images);

            // 更新教練資料
            $pdo->prepare("INSERT INTO coach_profiles (user_id, bio, specialty, achievements, certifications, years_experience, certification_images) 
                          VALUES (?, ?, ?, ?, ?, ?, ?) 
                          ON DUPLICATE KEY UPDATE bio = ?, specialty = ?, achievements = ?, certifications = ?, years_experience = ?, certification_images = ?")
                ->execute([$_SESSION['user_id'], $bio, $specialty, $achievements, $certifications, $years_experience, $cert_images_json,
                          $bio, $specialty, $achievements, $certifications, $years_experience, $cert_images_json]);
            
            $_SESSION['name'] = $name;
            if($avatar_path) $_SESSION['avatar'] = $avatar_path;
            $message = "專業檔案已更新！";
        } catch (Exception $e) { $error = $e->getMessage(); }
    }
}

$stmt = $pdo->prepare("SELECT u.*, cp.bio, cp.specialty, cp.achievements, cp.certifications, cp.certification_images, cp.coach_level, cp.years_experience, cp.base_hourly_rate 
                       FROM users u LEFT JOIN coach_profiles cp ON u.id = cp.user_id WHERE u.id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

// 解析社群平台
$social = json_decode($user['social_media'] ?? '{}', true) ?: [];
?>

<div class="container py-12 max-w-4xl">
    <!-- Cover Photo -->
    <div class="h-40 md:h-64 bg-gradient-to-r from-primary-light to-slate-800 rounded-t-3xl relative overflow-hidden border border-white/5 border-b-0">
        <div class="absolute inset-0 bg-[url('https://www.transparenttextures.com/patterns/carbon-fibre.png')] opacity-30"></div>
        <div class="absolute top-0 right-0 w-64 h-64 bg-accent/10 rounded-full blur-[80px]"></div>
        <div class="absolute bottom-4 right-6 text-white/10 font-bold text-4xl md:text-6xl select-none tracking-widest">COACH</div>
        <!-- 教練等級與時薪 -->
        <div class="absolute top-4 right-4 flex gap-2">
            <?php if ($user['coach_level']): ?>
            <div class="bg-accent/90 backdrop-blur-sm px-3 py-1 rounded-lg">
                <span class="text-white font-bold text-sm"><?php echo htmlspecialchars($user['coach_level']); ?></span>
            </div>
            <?php endif; ?>
            <?php if ($user['base_hourly_rate']): ?>
            <div class="bg-slate-900/80 backdrop-blur-sm px-3 py-1 rounded-lg">
                <span class="text-accent font-bold text-sm">NT$ <?php echo number_format($user['base_hourly_rate']); ?>/堂</span>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="glass-card rounded-t-none -mt-1 relative px-6 md:px-10 pb-12 pt-0 border-t-0">
        <form method="POST" enctype="multipart/form-data">
            <!-- Avatar & Header -->
            <div class="relative -top-12 md:-top-16 mb-[-2rem] md:mb-[-3rem] flex flex-col items-center md:items-start md:flex-row md:gap-8">
                <div class="relative group">
                    <div class="w-28 h-28 md:w-36 md:h-36 rounded-full border-4 border-primary bg-slate-800 overflow-hidden shadow-2xl">
                        <?php if ($user['avatar']): ?>
                            <img src="/assets/images/<?php echo htmlspecialchars($user['avatar']); ?>" class="w-full h-full object-cover">
                        <?php else: ?>
                            <div class="w-full h-full flex items-center justify-center text-slate-500"><i class="fas fa-user-tie text-4xl"></i></div>
                        <?php endif; ?>
                    </div>
                    <label class="absolute bottom-0 right-0 w-8 h-8 md:w-10 md:h-10 bg-accent rounded-full flex items-center justify-center text-white cursor-pointer hover:bg-orange-600 transition-colors shadow-lg border-2 border-primary">
                        <i class="fas fa-camera text-xs md:text-sm"></i>
                        <input type="file" name="avatar" accept="image/*" class="hidden" onchange="this.form.submit()">
                    </label>
                </div>
                
                <div class="mt-4 md:mt-20 text-center md:text-left">
                    <h2 class="text-2xl md:text-3xl font-bold text-white mb-1"><?php echo htmlspecialchars($user['name']); ?></h2>
                    <?php if ($user['name_en']): ?>
                        <p class="text-slate-300 text-sm mb-1"><?php echo htmlspecialchars($user['name_en']); ?></p>
                    <?php endif; ?>
                    <p class="text-accent font-bold text-sm uppercase tracking-wider"><?php echo htmlspecialchars($user['specialty'] ?? '尚未設定專長'); ?></p>
                    <?php if ($user['years_experience']): ?>
                        <p class="text-slate-400 text-sm mt-1"><?php echo $user['years_experience']; ?> 年教學經驗</p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Alerts -->
            <?php if ($message): ?>
                <div class="mt-12 mb-6 p-4 rounded-xl bg-green-500/10 border border-green-500/20 text-green-400 flex items-center gap-3">
                    <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="mt-12 mb-6 p-4 rounded-xl bg-red-500/10 border border-red-500/20 text-red-400 flex items-center gap-3">
                    <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <!-- Form Fields -->
            <div class="mt-8 space-y-8">
                <!-- 基本資料 -->
                <div>
                    <h3 class="text-lg font-bold text-white mb-6 flex items-center gap-2">
                        <i class="fas fa-user text-accent"></i> 基本資料
                    </h3>
                    <div class="grid md:grid-cols-2 gap-6">
                        <div class="form-group">
                            <label>中文姓名</label>
                            <input type="text" name="name" value="<?php echo htmlspecialchars($user['name']); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>英文全名</label>
                            <input type="text" name="name_en" value="<?php echo htmlspecialchars($user['name_en'] ?? ''); ?>" placeholder="請輸入英文全名">
                        </div>
                        <div class="form-group">
                            <label>電子信箱</label>
                            <input type="email" name="email" value="<?php echo htmlspecialchars($user['email']); ?>">
                        </div>
                        <div class="form-group">
                            <label>電話</label>
                            <input type="tel" name="phone" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>" placeholder="0912-345-678">
                        </div>
                    </div>
                </div>

                <!-- 專業資料 -->
                <div class="border-t border-white/5 pt-8">
                    <h3 class="text-lg font-bold text-white mb-6 flex items-center gap-2">
                        <i class="fas fa-trophy text-accent"></i> 專業資料
                    </h3>
                    <div class="grid md:grid-cols-2 gap-6">
                        <div class="form-group">
                            <label>最高學歷</label>
                            <input type="text" name="highest_education" value="<?php echo htmlspecialchars($user['highest_education'] ?? ''); ?>" placeholder="例如：國立體育大學 運動科學系">
                        </div>
                        <div class="form-group">
                            <label>教學年資</label>
                            <input type="number" name="years_experience" value="<?php echo intval($user['years_experience'] ?? 0); ?>" min="0" max="50">
                        </div>
                        <div class="form-group md:col-span-2">
                            <label>專長領域</label>
                            <input type="text" name="specialty" value="<?php echo htmlspecialchars($user['specialty'] ?? ''); ?>" placeholder="例如：網球、單打、雙打、體能訓練 (用逗號分隔)">
                        </div>
                        <div class="form-group md:col-span-2">
                            <label>教練簡介</label>
                            <textarea name="bio" rows="4" placeholder="請介紹您的教學風格與理念..."><?php echo htmlspecialchars($user['bio'] ?? ''); ?></textarea>
                            <p class="text-xs text-slate-500 mt-2">這段文字將顯示在學員選課頁面</p>
                        </div>
                        <div class="form-group md:col-span-2">
                            <label>歷年成就</label>
                            <textarea name="achievements" rows="4" placeholder="例如：&#10;2023 全國網球錦標賽 冠軍&#10;2022 亞洲青年網球賽 季軍"><?php echo htmlspecialchars($user['achievements'] ?? ''); ?></textarea>
                        </div>
                        <div class="form-group md:col-span-2">
                            <label>專業證照</label>
                            <textarea name="certifications" rows="3" placeholder="例如：&#10;中華民國網球協會 C級教練證&#10;運動傷害防護員證照"><?php echo htmlspecialchars($user['certifications'] ?? ''); ?></textarea>
                        </div>
                        <div class="form-group md:col-span-2">
                            <label>證照圖片</label>
                            <p class="text-xs text-slate-500 mb-2">學員點擊證照名稱時會顯示此圖片</p>
                            <?php 
                            $cert_images = json_decode($user['certification_images'] ?? '[]', true) ?: [];
                            if (!empty($cert_images)): 
                            ?>
                            <div class="flex flex-wrap gap-2 mb-3">
                                <?php foreach ($cert_images as $img): ?>
                                <div class="relative group">
                                    <img src="/assets/images/<?php echo htmlspecialchars($img); ?>" class="w-20 h-20 object-cover rounded-lg border border-white/10">
                                    <button type="button" onclick="removeCertImage('<?php echo htmlspecialchars($img); ?>')" class="absolute -top-2 -right-2 w-5 h-5 bg-red-500 rounded-full text-white text-xs opacity-0 group-hover:opacity-100 transition-opacity">×</button>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <?php endif; ?>
                            <input type="file" name="certification_image" accept="image/*" class="text-sm text-slate-400 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:bg-accent file:text-white file:cursor-pointer hover:file:bg-accent/80">
                        </div>
                    </div>
                </div>

                <!-- 社群平台 -->
                <div class="border-t border-white/5 pt-8">
                    <h3 class="text-lg font-bold text-white mb-6 flex items-center gap-2">
                        <i class="fas fa-share-alt text-accent"></i> 社群平台
                    </h3>
                    <div class="grid md:grid-cols-2 gap-6">
                        <div class="form-group">
                            <label><i class="fab fa-facebook text-blue-500 mr-2"></i>Facebook</label>
                            <input type="url" name="social_facebook" value="<?php echo htmlspecialchars($social['facebook'] ?? ''); ?>" placeholder="請輸入 Facebook 網址">
                        </div>
                        <div class="form-group">
                            <label><i class="fab fa-instagram text-pink-500 mr-2"></i>Instagram</label>
                            <input type="url" name="social_instagram" value="<?php echo htmlspecialchars($social['instagram'] ?? ''); ?>" placeholder="請輸入 Instagram 網址">
                        </div>
                        <div class="form-group">
                            <label><i class="fab fa-youtube text-red-500 mr-2"></i>YouTube</label>
                            <input type="url" name="social_youtube" value="<?php echo htmlspecialchars($social['youtube'] ?? ''); ?>" placeholder="請輸入 YouTube 網址">
                        </div>
                        <div class="form-group">
                            <label><i class="fab fa-line text-green-500 mr-2"></i>LINE ID</label>
                            <input type="text" name="social_line" value="<?php echo htmlspecialchars($social['line'] ?? ''); ?>" placeholder="請輸入 LINE ID">
                        </div>
                    </div>
                </div>

                <!-- 安全性設定 -->
                <div class="border-t border-white/5 pt-8">
                    <h3 class="text-lg font-bold text-white mb-6 flex items-center gap-2">
                        <i class="fas fa-lock text-accent"></i> 安全性設定
                    </h3>
                    <div class="grid md:grid-cols-2 gap-6">
                        <div class="form-group">
                            <label>新密碼 (留空則不修改)</label>
                            <input type="password" name="new_password" placeholder="輸入新密碼">
                        </div>
                        <div class="form-group">
                            <label>確認新密碼</label>
                            <input type="password" name="confirm_password" placeholder="再次輸入新密碼">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Action Bar -->
            <div class="mt-10 flex justify-end sticky bottom-0 md:static bg-primary/95 md:bg-transparent p-4 md:p-0 -mx-6 md:mx-0 border-t border-white/10 md:border-0 backdrop-blur-md md:backdrop-blur-none z-10">
                <button type="submit" class="btn btn-primary w-full md:w-auto px-10 py-3 shadow-lg">
                    <i class="fas fa-save mr-2"></i> 儲存檔案
                </button>
            </div>
        </form>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
