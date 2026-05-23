<?php
require_once '../config.php';
requireRole('admin');

$page_title = '優惠管理';
$message = '';
$error = '';

// 處理 POST 請求
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';
    
    try {
        if ($action == 'create') {
            $bg_image = handleImageUpload('background_image', 'promo');
            
            $stmt = $pdo->prepare("INSERT INTO promotions (title, description, discount_type, discount_value, min_purchase, start_date, end_date, promo_code, usage_limit, background_image) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $_POST['title'],
                $_POST['description'],
                $_POST['discount_type'],
                $_POST['discount_value'],
                $_POST['min_purchase'] ?? 0,
                $_POST['start_date'],
                $_POST['end_date'],
                $_POST['promo_code'] ?: null,
                $_POST['usage_limit'] ?: null,
                $bg_image
            ]);
            $message = "優惠活動已建立！";
        }
        elseif ($action == 'update') {
            $promo_id = intval($_POST['promo_id']);
            $bg_image = handleImageUpload('background_image', 'promo');
            
            if ($bg_image) {
                $stmt = $pdo->prepare("UPDATE promotions SET title=?, description=?, discount_type=?, discount_value=?, min_purchase=?, start_date=?, end_date=?, promo_code=?, usage_limit=?, background_image=? WHERE id=?");
                $stmt->execute([
                    $_POST['title'], $_POST['description'], $_POST['discount_type'], $_POST['discount_value'],
                    $_POST['min_purchase'] ?? 0, $_POST['start_date'], $_POST['end_date'],
                    $_POST['promo_code'] ?: null, $_POST['usage_limit'] ?: null, $bg_image, $promo_id
                ]);
            } else {
                $stmt = $pdo->prepare("UPDATE promotions SET title=?, description=?, discount_type=?, discount_value=?, min_purchase=?, start_date=?, end_date=?, promo_code=?, usage_limit=? WHERE id=?");
                $stmt->execute([
                    $_POST['title'], $_POST['description'], $_POST['discount_type'], $_POST['discount_value'],
                    $_POST['min_purchase'] ?? 0, $_POST['start_date'], $_POST['end_date'],
                    $_POST['promo_code'] ?: null, $_POST['usage_limit'] ?: null, $promo_id
                ]);
            }
            $message = "優惠活動已更新！";
        }
        elseif ($action == 'update_image_position') {
            $promo_id = intval($_POST['promo_id']);
            $position = $_POST['image_position'] ?? 'center';
            $pdo->prepare("UPDATE promotions SET image_position = ? WHERE id = ?")->execute([$position, $promo_id]);
            $message = "圖片位置已更新";
        }
        elseif ($action == 'toggle') {
            $pdo->prepare("UPDATE promotions SET is_active = NOT is_active WHERE id = ?")->execute([$_POST['promo_id']]);
            $message = "狀態已更新";
        }
        elseif ($action == 'delete') {
            $pdo->prepare("DELETE FROM promotions WHERE id = ?")->execute([$_POST['promo_id']]);
            $message = "優惠已刪除";
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// 讀取優惠列表
$promotions = $pdo->query("SELECT * FROM promotions ORDER BY end_date DESC")->fetchAll();

// 計算優惠狀態
function getPromoStatus($promo) {
    $now = new DateTime();
    $start = new DateTime($promo['start_date']);
    $end = new DateTime($promo['end_date']);
    
    if (!$promo['is_active']) return ['label' => '已停用', 'class' => 'bg-slate-500/20 text-slate-400'];
    if ($now < $start) return ['label' => '即將開始', 'class' => 'bg-blue-500/20 text-blue-400'];
    if ($now > $end) return ['label' => '已結束', 'class' => 'bg-red-500/20 text-red-400'];
    return ['label' => '進行中', 'class' => 'bg-green-500/20 text-green-400'];
}

require_once '../includes/admin_header.php';
?>

<div class="max-w-6xl mx-auto">
    <!-- Header -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-8 gap-4">
        <div>
            <h1 class="text-3xl font-bold text-white flex items-center gap-3">
                <div class="w-12 h-12 rounded-xl bg-gradient-to-tr from-yellow-500 to-orange-500 flex items-center justify-center shadow-lg">
                    <i class="fas fa-tags text-2xl text-white"></i>
                </div>
                限時優惠管理
            </h1>
            <p class="text-slate-400 mt-2 ml-15">建立與管理促銷活動</p>
        </div>
    </div>

    <!-- Alerts -->
    <?php if ($message): ?>
        <div class="mb-6 p-4 rounded-xl bg-green-500/10 border border-green-500/20 text-green-400 flex items-center gap-3">
            <i class="fas fa-check-circle text-xl"></i> <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="mb-6 p-4 rounded-xl bg-red-500/10 border border-red-500/20 text-red-400 flex items-center gap-3">
            <i class="fas fa-exclamation-circle text-xl"></i> <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>

    <div class="grid lg:grid-cols-3 gap-8">
        <!-- 新增優惠表單 -->
        <div class="lg:col-span-1">
            <div class="glass-card p-6 sticky top-24">
                <h3 class="text-lg font-bold text-white mb-6 flex items-center gap-2">
                    <i class="fas fa-plus-circle text-accent"></i> 新增優惠
                </h3>
                <form method="POST" enctype="multipart/form-data" class="space-y-4">
                    <input type="hidden" name="action" value="create">
                    
                    <div class="form-group">
                        <label>優惠標題 *</label>
                        <input type="text" name="title" required placeholder="例如：新年特惠 8 折">
                    </div>
                    
                    <div class="form-group">
                        <label>優惠說明</label>
                        <textarea name="description" rows="2" placeholder="優惠詳細說明..."></textarea>
                    </div>
                    
                    <div class="grid grid-cols-2 gap-4">
                        <div class="form-group">
                            <label>折扣類型</label>
                            <select name="discount_type">
                                <option value="percentage">百分比折扣</option>
                                <option value="fixed">固定金額</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>折扣值 *</label>
                            <input type="number" name="discount_value" required placeholder="20" step="0.01">
                            <p class="text-xs text-slate-500 mt-1">百分比填 20 = 8折</p>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>最低消費金額</label>
                        <input type="number" name="min_purchase" placeholder="0" value="0">
                    </div>
                    
                    <div class="grid grid-cols-2 gap-4">
                        <div class="form-group">
                            <label>開始時間 *</label>
                            <div class="grid grid-cols-2 gap-2">
                                <input type="date" name="start_date" required class="text-sm">
                                <select name="start_time" required class="text-sm">
                                    <?php for ($h = 0; $h < 24; $h++): for ($m = 0; $m < 60; $m += 30): ?>
                                        <option value="<?php echo sprintf('%02d:%02d', $h, $m); ?>"><?php echo sprintf('%02d:%02d', $h, $m); ?></option>
                                    <?php endfor; endfor; ?>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>結束時間 *</label>
                            <div class="grid grid-cols-2 gap-2">
                                <input type="date" name="end_date" required class="text-sm">
                                <select name="end_time" required class="text-sm">
                                    <?php for ($h = 0; $h < 24; $h++): for ($m = 0; $m < 60; $m += 30): ?>
                                        <option value="<?php echo sprintf('%02d:%02d', $h, $m); ?>"><?php echo sprintf('%02d:%02d', $h, $m); ?></option>
                                    <?php endfor; endfor; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="grid grid-cols-2 gap-4">
                        <div class="form-group">
                            <label>優惠碼</label>
                            <input type="text" name="promo_code" placeholder="NEWYEAR2026">
                        </div>
                        <div class="form-group">
                            <label>使用次數限制</label>
                            <input type="number" name="usage_limit" placeholder="不限">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>橫幅圖片</label>
                        <div class="relative border-2 border-dashed border-slate-600 rounded-xl p-4 text-center hover:border-accent transition-colors cursor-pointer bg-slate-800/50">
                            <input type="file" name="background_image" accept="image/*" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer">
                            <i class="fas fa-image text-2xl text-slate-500 mb-2"></i>
                            <p class="text-xs text-slate-400">點擊上傳圖片</p>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-primary w-full">
                        <i class="fas fa-plus mr-2"></i> 建立優惠
                    </button>
                </form>
            </div>
        </div>

        <!-- 優惠列表 -->
        <div class="lg:col-span-2 space-y-4">
            <?php if (count($promotions) > 0): ?>
                <?php foreach ($promotions as $promo): 
                    $status = getPromoStatus($promo);
                ?>
                <?php $img_pos = $promo['image_position'] ?? 'center'; ?>
                <div class="glass-card p-0 overflow-hidden <?php echo $promo['is_active'] ? '' : 'opacity-60'; ?>" x-data="{ editing: false, showImageSettings: false }">
                    <?php if ($promo['background_image']): ?>
                    <div class="h-40 relative overflow-hidden">
                        <img src="/assets/images/<?php echo htmlspecialchars($promo['background_image']); ?>" 
                             class="w-full h-full object-cover" style="object-position: <?php echo htmlspecialchars($img_pos); ?>;">
                        <div class="absolute inset-0 bg-gradient-to-r from-slate-900/90 to-transparent"></div>
                        <div class="absolute bottom-4 left-6">
                            <h3 class="text-xl font-bold text-white"><?php echo htmlspecialchars($promo['title']); ?></h3>
                        </div>
                        <button @click="showImageSettings = !showImageSettings" class="absolute top-3 right-3 w-8 h-8 rounded-lg bg-black/50 text-white/70 hover:text-white hover:bg-black/70 flex items-center justify-center transition-colors" title="調整圖片顯示位置">
                            <i class="fas fa-crop-alt text-xs"></i>
                        </button>
                    </div>
                    <!-- 圖片位置調整 -->
                    <div x-show="showImageSettings" x-collapse class="bg-slate-800/80 border-b border-white/5 px-6 py-3">
                        <form method="POST" class="flex items-center gap-3">
                            <input type="hidden" name="action" value="update_image_position">
                            <input type="hidden" name="promo_id" value="<?php echo $promo['id']; ?>">
                            <span class="text-xs text-slate-400 flex-shrink-0"><i class="fas fa-crop-alt mr-1"></i>圖片焦點：</span>
                            <div class="flex gap-1">
                                <?php foreach (['top' => '上方', 'center' => '置中', 'bottom' => '下方', 'left' => '左側', 'right' => '右側'] as $pos => $posLabel): ?>
                                <button type="submit" name="image_position" value="<?php echo $pos; ?>" 
                                    class="px-2.5 py-1 rounded text-xs font-bold transition-colors <?php echo $img_pos == $pos ? 'bg-accent text-white' : 'bg-slate-700 text-slate-400 hover:text-white'; ?>">
                                    <?php echo $posLabel; ?>
                                </button>
                                <?php endforeach; ?>
                            </div>
                        </form>
                    </div>
                    <?php else: ?>
                    <div class="p-6 pb-0">
                        <h3 class="text-xl font-bold text-white"><?php echo htmlspecialchars($promo['title']); ?></h3>
                    </div>
                    <?php endif; ?>
                    
                    <!-- 顯示模式 -->
                    <div x-show="!editing" class="p-6">
                        <div class="flex flex-wrap items-center gap-3 mb-4">
                            <span class="px-3 py-1 rounded-full text-xs font-bold <?php echo $status['class']; ?>">
                                <?php echo $status['label']; ?>
                            </span>
                            <span class="text-accent font-bold text-lg">
                                <?php if ($promo['discount_type'] == 'percentage'): ?>
                                    <?php echo (100 - $promo['discount_value']); ?> 折
                                <?php else: ?>
                                    減 $<?php echo number_format($promo['discount_value']); ?>
                                <?php endif; ?>
                            </span>
                            <?php if ($promo['promo_code']): ?>
                                <span class="px-2 py-1 rounded bg-slate-700 text-slate-300 text-xs font-mono">
                                    <?php echo htmlspecialchars($promo['promo_code']); ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        
                        <?php if ($promo['description']): ?>
                            <p class="text-slate-400 text-sm mb-4"><?php echo htmlspecialchars($promo['description']); ?></p>
                        <?php endif; ?>
                        
                        <div class="flex flex-wrap gap-4 text-sm text-slate-400 mb-4">
                            <div>
                                <i class="fas fa-calendar-alt mr-1"></i>
                                <?php echo date('Y/m/d H:i', strtotime($promo['start_date'])); ?> ~ <?php echo date('Y/m/d H:i', strtotime($promo['end_date'])); ?>
                            </div>
                            <?php if ($promo['min_purchase'] > 0): ?>
                            <div>
                                <i class="fas fa-shopping-cart mr-1"></i>
                                滿 $<?php echo number_format($promo['min_purchase']); ?>
                            </div>
                            <?php endif; ?>
                            <?php if ($promo['usage_limit']): ?>
                            <div>
                                <i class="fas fa-users mr-1"></i>
                                <?php echo $promo['used_count'] ?? 0; ?>/<?php echo $promo['usage_limit']; ?> 已使用
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="flex gap-2">
                            <button @click="editing = true" class="btn btn-outline text-sm py-2 px-4">
                                <i class="fas fa-pen mr-1"></i> 編輯
                            </button>
                            <form method="POST" class="inline">
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="promo_id" value="<?php echo $promo['id']; ?>">
                                <button type="submit" class="btn btn-outline text-sm py-2 px-4">
                                    <?php echo $promo['is_active'] ? '<i class="fas fa-pause mr-1"></i> 停用' : '<i class="fas fa-play mr-1"></i> 啟用'; ?>
                                </button>
                            </form>
                            <form method="POST" class="inline" onsubmit="return confirm('確定刪除此優惠？');">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="promo_id" value="<?php echo $promo['id']; ?>">
                                <button type="submit" class="btn btn-outline text-sm py-2 px-4 text-red-400 border-red-400/30 hover:bg-red-500/20">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- 編輯模式 -->
                    <div x-show="editing" x-cloak class="p-6 border-t border-white/5">
                        <div class="flex items-center gap-2 mb-4 text-blue-400 text-sm font-bold"><i class="fas fa-pen"></i>編輯優惠</div>
                        <form method="POST" enctype="multipart/form-data" class="space-y-3">
                            <input type="hidden" name="action" value="update">
                            <input type="hidden" name="promo_id" value="<?php echo $promo['id']; ?>">
                            <div class="grid grid-cols-2 gap-3">
                                <div class="col-span-2 form-group">
                                    <label class="text-xs text-slate-400">優惠標題</label>
                                    <input type="text" name="title" required value="<?php echo htmlspecialchars($promo['title']); ?>" class="text-sm">
                                </div>
                                <div class="col-span-2 form-group">
                                    <label class="text-xs text-slate-400">說明</label>
                                    <textarea name="description" rows="2" class="text-sm"><?php echo htmlspecialchars($promo['description'] ?? ''); ?></textarea>
                                </div>
                                <div class="form-group">
                                    <label class="text-xs text-slate-400">折扣類型</label>
                                    <select name="discount_type" class="text-sm">
                                        <option value="percentage" <?php echo $promo['discount_type'] == 'percentage' ? 'selected' : ''; ?>>百分比</option>
                                        <option value="fixed" <?php echo $promo['discount_type'] == 'fixed' ? 'selected' : ''; ?>>固定金額</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="text-xs text-slate-400">折扣值</label>
                                    <input type="number" name="discount_value" required value="<?php echo $promo['discount_value']; ?>" step="0.01" class="text-sm">
                                </div>
                                <div class="form-group">
                                    <label class="text-xs text-slate-400">開始時間</label>
                                    <div class="grid grid-cols-2 gap-2">
                                        <input type="date" name="start_date" required value="<?php echo date('Y-m-d', strtotime($promo['start_date'])); ?>" class="text-sm">
                                        <select name="start_time" required class="text-sm">
                                            <?php 
                                            $current_start_time = date('H:i', strtotime($promo['start_date']));
                                            for ($h = 0; $h < 24; $h++): for ($m = 0; $m < 60; $m += 30): 
                                                $time = sprintf('%02d:%02d', $h, $m);
                                                $selected = ($time === $current_start_time) ? 'selected' : '';
                                            ?>
                                                <option value="<?php echo $time; ?>" <?php echo $selected; ?>><?php echo $time; ?></option>
                                            <?php endfor; endfor; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label class="text-xs text-slate-400">結束時間</label>
                                    <div class="grid grid-cols-2 gap-2">
                                        <input type="date" name="end_date" required value="<?php echo date('Y-m-d', strtotime($promo['end_date'])); ?>" class="text-sm">
                                        <select name="end_time" required class="text-sm">
                                            <?php 
                                            $current_end_time = date('H:i', strtotime($promo['end_date']));
                                            for ($h = 0; $h < 24; $h++): for ($m = 0; $m < 60; $m += 30): 
                                                $time = sprintf('%02d:%02d', $h, $m);
                                                $selected = ($time === $current_end_time) ? 'selected' : '';
                                            ?>
                                                <option value="<?php echo $time; ?>" <?php echo $selected; ?>><?php echo $time; ?></option>
                                            <?php endfor; endfor; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label class="text-xs text-slate-400">最低消費</label>
                                    <input type="number" name="min_purchase" value="<?php echo $promo['min_purchase']; ?>" class="text-sm">
                                </div>
                                <div class="form-group">
                                    <label class="text-xs text-slate-400">優惠碼</label>
                                    <input type="text" name="promo_code" value="<?php echo htmlspecialchars($promo['promo_code'] ?? ''); ?>" class="text-sm">
                                </div>
                                <div class="form-group">
                                    <label class="text-xs text-slate-400">使用次數限制</label>
                                    <input type="number" name="usage_limit" value="<?php echo $promo['usage_limit'] ?? ''; ?>" placeholder="不限" class="text-sm">
                                </div>
                                <div class="form-group">
                                    <label class="text-xs text-slate-400">更換圖片</label>
                                    <input type="file" name="background_image" accept="image/*" class="text-xs text-slate-400">
                                </div>
                            </div>
                            <div class="flex gap-2 pt-2">
                                <button type="submit" class="px-4 py-2 rounded-lg bg-blue-500/20 text-blue-400 hover:bg-blue-500/30 text-sm font-bold"><i class="fas fa-save mr-1"></i>儲存</button>
                                <button type="button" @click="editing = false" class="px-4 py-2 rounded-lg bg-slate-700/50 text-slate-400 hover:text-white text-sm font-bold">取消</button>
                            </div>
                        </form>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="glass-card p-12 text-center">
                    <i class="fas fa-tags text-5xl text-slate-600 mb-4"></i>
                    <h3 class="text-xl font-bold text-white mb-2">尚無優惠活動</h3>
                    <p class="text-slate-400">建立您的第一個限時優惠吧！</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once '../includes/admin_footer.php'; ?>
