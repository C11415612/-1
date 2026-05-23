<?php
require_once '../config.php';
requireRole('student');
require_once '../includes/header.php';

$message = '';
$error = '';

// 更新邏輯
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = trim($_POST['name']);
    $nickname = trim($_POST['nickname'] ?? '');
    $name_en = trim($_POST['name_en'] ?? '');
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone'] ?? '');
    $residence = trim($_POST['residence'] ?? '');
    $birthday = $_POST['birthday'] ?? null;
    $id_last4 = trim($_POST['id_last4'] ?? '');
    $tennis_level_custom = trim($_POST['tennis_level_custom'] ?? '');
    $bio = trim($_POST['bio'] ?? '');
    $health_status = trim($_POST['health_status'] ?? '');
    $learning_goals = trim($_POST['learning_goals'] ?? '');
    $line_id = trim($_POST['line_id'] ?? '');
    $referral_source = trim($_POST['referral_source'] ?? '');
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    // 密碼確認
    if (!empty($new_password) && $new_password !== $confirm_password) {
        $error = '兩次密碼輸入不一致';
    } else {
        try {
            $avatar_path = handleImageUpload('avatar', 'avatar_' . $_SESSION['user_id']);
            
            $sql = "UPDATE users SET name = ?, nickname = ?, name_en = ?, email = ?, phone = ?, residence = ?, birthday = ?, id_last4 = ?, tennis_level_custom = ?, bio = ?, health_status = ?, learning_goals = ?, line_id = ?, referral_source = ?";
            $params = [$name, $nickname, $name_en, $email, $phone, $residence, $birthday ?: null, $id_last4, $tennis_level_custom, $bio, $health_status, $learning_goals, $line_id, $referral_source];
            
            if ($avatar_path) { $sql .= ", avatar = ?"; $params[] = $avatar_path; }
            if (!empty($new_password)) { $sql .= ", password = ?"; $params[] = password_hash($new_password, PASSWORD_DEFAULT); }
            $sql .= " WHERE id = ?";
            $params[] = $_SESSION['user_id'];
            
            $pdo->prepare($sql)->execute($params);
            $_SESSION['name'] = $name;
            if($avatar_path) $_SESSION['avatar'] = $avatar_path;
            $message = "個人資料已更新！";
        } catch (Exception $e) { $error = $e->getMessage(); }
    }
}

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();


// 計算年齡
$age = null;
if ($user['birthday']) {
    $birthday = new DateTime($user['birthday']);
    $today = new DateTime();
    $age = $birthday->diff($today)->y;
}
?>

<div class="container py-12 max-w-4xl">
    <!-- Cover Photo -->
    <div class="h-48 bg-gradient-to-r from-slate-800 to-primary-light rounded-t-3xl relative overflow-hidden border border-white/5 border-b-0">
        <div class="absolute inset-0 bg-[url('https://www.transparenttextures.com/patterns/carbon-fibre.png')] opacity-20"></div>
        <div class="absolute bottom-4 right-6 text-white/20 font-bold text-6xl select-none">PROFILE</div>
        <!-- 點數顯示 -->
        <div class="absolute top-4 right-4 bg-slate-900/80 backdrop-blur-sm px-4 py-2 rounded-xl border border-white/10">
            <div class="flex items-center gap-2">
                <i class="fas fa-coins text-accent"></i>
                <span class="text-white font-bold text-xl"><?php echo $user['credits']; ?></span>
                <span class="text-slate-400 text-xs">點數</span>
            </div>
        </div>
    </div>

    <div class="glass-card rounded-t-none -mt-1 relative px-8 pb-12 pt-0 border-t-0">
        <form method="POST" enctype="multipart/form-data">
            <!-- Avatar Upload (Floating) -->
            <div class="relative -top-16 mb-[-3rem] flex flex-col items-center md:items-start md:flex-row md:gap-6">
                <div class="relative group">
                    <div class="w-32 h-32 rounded-full border-4 border-primary bg-slate-800 overflow-hidden shadow-xl">
                        <?php if ($user['avatar']): ?>
                            <img src="/assets/images/<?php echo htmlspecialchars($user['avatar']); ?>" class="w-full h-full object-cover">
                        <?php else: ?>
                            <div class="w-full h-full flex items-center justify-center text-slate-500"><i class="fas fa-user text-4xl"></i></div>
                        <?php endif; ?>
                    </div>
                    <label class="absolute bottom-0 right-0 w-8 h-8 bg-accent rounded-full flex items-center justify-center text-white cursor-pointer hover:bg-orange-600 transition-colors shadow-lg border-2 border-primary">
                        <i class="fas fa-camera text-xs"></i>
                        <input type="file" name="avatar" accept="image/*" class="hidden" onchange="this.form.submit()">
                    </label>
                </div>
                
                <div class="mt-16 md:mt-20 text-center md:text-left">
                    <h2 class="text-3xl font-bold text-white mb-1"><?php echo htmlspecialchars($user['nickname'] ?: $user['name']); ?></h2>
                    <?php if ($user['nickname'] && $user['name']): ?>
                        <p class="text-slate-300 text-sm mb-1"><?php echo htmlspecialchars($user['name']); ?></p>
                    <?php endif; ?>
                    <div class="flex flex-wrap items-center gap-2 justify-center md:justify-start">
                        <span class="text-slate-400 text-sm">學員會員 Since <?php echo date('Y', strtotime($user['created_at'])); ?></span>
                        <?php if ($user['tennis_level_custom']): ?>
                            <span class="px-2 py-0.5 rounded bg-accent/20 text-accent text-xs font-bold">
                                <?php echo htmlspecialchars($user['tennis_level_custom']); ?>
                            </span>
                        <?php endif; ?>
                        <?php if ($age): ?>
                            <span class="text-slate-500 text-sm"><?php echo $age; ?> 歲</span>
                        <?php endif; ?>
                    </div>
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
            <div class="mt-12 space-y-8">
                <!-- 基本資料 -->
                <div>
                    <h3 class="text-lg font-bold text-white mb-6 flex items-center gap-2">
                        <i class="fas fa-user text-accent"></i> 基本資料
                    </h3>
                    <div class="grid md:grid-cols-2 gap-6">
                        <div class="form-group">
                            <label>真實姓名 <span class="text-red-400">*</span></label>
                            <input type="text" name="name" value="<?php echo htmlspecialchars($user['name']); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>暱稱</label>
                            <input type="text" name="nickname" value="<?php echo htmlspecialchars($user['nickname'] ?? ''); ?>" placeholder="您希望教練稱呼您的方式">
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
                        <div class="form-group">
                            <label>居住地</label>
                            <input type="text" name="residence" value="<?php echo htmlspecialchars($user['residence'] ?? ''); ?>" placeholder="例如：台北市信義區">
                        </div>
                        <div class="form-group">
                            <label>生日</label>
                            <input type="date" name="birthday" value="<?php echo $user['birthday'] ?? ''; ?>">
                        </div>
                        <div class="form-group">
                            <label>身分證後4碼 (選填)</label>
                            <input type="text" name="id_last4" value="<?php echo htmlspecialchars($user['id_last4'] ?? ''); ?>" placeholder="1234" maxlength="4">
                        </div>
                        <div class="form-group">
                            <label>網球程度</label>
                            <input type="text" name="tennis_level_custom" value="<?php echo htmlspecialchars($user['tennis_level_custom'] ?? ''); ?>" placeholder="例如：初學者、打過3年、校隊經驗...">
                        </div>
                        <div class="form-group">
                            <label>LINE ID</label>
                            <input type="text" name="line_id" value="<?php echo htmlspecialchars($user['line_id'] ?? ''); ?>" placeholder="您的 LINE ID">
                        </div>
                    </div>
                </div>

                <!-- 自我簡介 -->
                <div class="border-t border-white/5 pt-8">
                    <h3 class="text-lg font-bold text-white mb-6 flex items-center gap-2">
                        <i class="fas fa-comment-dots text-accent"></i> 自我簡介
                    </h3>
                    <div class="space-y-6">
                        <div class="form-group">
                            <label>自我簡介</label>
                            <textarea name="bio" rows="3" placeholder="簡單介紹一下自己..."><?php echo htmlspecialchars($user['bio'] ?? ''); ?></textarea>
                        </div>
                        <div class="form-group">
                            <label>健康狀況</label>
                            <textarea name="health_status" rows="2" placeholder="請說明您的健康狀況，例如：過去傷病、需要注意的事項..."><?php echo htmlspecialchars($user['health_status'] ?? ''); ?></textarea>
                        </div>
                        <div class="form-group">
                            <label>學習目標</label>
                            <textarea name="learning_goals" rows="2" placeholder="您希望透過課程達成什麼目標？"><?php echo htmlspecialchars($user['learning_goals'] ?? ''); ?></textarea>
                        </div>
                        <div class="form-group">
                            <label>如何認識我們</label>
                            <select name="referral_source">
                                <option value="">請選擇</option>
                                <option value="朋友推薦" <?php echo ($user['referral_source'] ?? '') == '朋友推薦' ? 'selected' : ''; ?>>朋友推薦</option>
                                <option value="網路搜尋" <?php echo ($user['referral_source'] ?? '') == '網路搜尋' ? 'selected' : ''; ?>>網路搜尋</option>
                                <option value="社群媒體" <?php echo ($user['referral_source'] ?? '') == '社群媒體' ? 'selected' : ''; ?>>社群媒體</option>
                                <option value="場地看到" <?php echo ($user['referral_source'] ?? '') == '場地看到' ? 'selected' : ''; ?>>場地看到</option>
                                <option value="其他" <?php echo ($user['referral_source'] ?? '') == '其他' ? 'selected' : ''; ?>>其他</option>
                            </select>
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

            <div class="mt-8 flex justify-end gap-4">
                <a href="history.php" class="btn btn-outline">
                    <i class="fas fa-history mr-2"></i> 上課紀錄
                </a>
                <button type="submit" class="btn btn-primary px-8">
                    <i class="fas fa-save mr-2"></i> 儲存變更
                </button>
            </div>
        </form>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
