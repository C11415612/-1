<?php
require_once '../config.php';
requireRole('admin');

$page_title = '公告管理';
$message = '';
$error = '';

// 處理 POST 請求
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';
    
    try {
        if ($action == 'create') {
            // 處理裁切後的圖片（base64）或一般上傳
            $banner_image = null;
            if (!empty($_POST['cropped_image'])) {
                $data = $_POST['cropped_image'];
                if (preg_match('/^data:image\/(png|jpe?g|webp|gif);base64,/', $data, $m)) {
                    $ext = ($m[1] === 'jpeg') ? 'jpg' : $m[1];
                    $data = preg_replace('/^data:image\/[^;]+;base64,/', '', $data);
                    $decoded = base64_decode($data);
                    if ($decoded !== false && strlen($decoded) < 5 * 1024 * 1024) {
                        $filename = 'announcement_' . time() . '_' . mt_rand(1000,9999) . '.' . $ext;
                        $upload_dir = dirname(__DIR__) . '/assets/images/';
                        if (file_put_contents($upload_dir . $filename, $decoded)) {
                            $banner_image = $filename;
                        }
                    }
                }
            }
            if (!$banner_image) {
                $banner_image = handleImageUpload('banner_image', 'announcement');
            }
            
            $stmt = $pdo->prepare("INSERT INTO announcements (title, content, banner_image, type, layout, is_active, start_date, start_time, end_date, end_time) VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?, ?)");
            $stmt->execute([
                $_POST['title'],
                $_POST['content'],
                $banner_image,
                $_POST['type'] ?? 'info',
                $_POST['layout'] ?? 'default',
                $_POST['start_date'] ?: null,
                $_POST['start_time'] ?: null,
                $_POST['end_date'] ?: null,
                $_POST['end_time'] ?: null
            ]);
            $message = "公告已發布";
        }
        elseif ($action == 'update') {
            $ann_id = intval($_POST['announcement_id']);
            
            // 處理裁切後的圖片
            $banner_image = null;
            if (!empty($_POST['edit_cropped_image'])) {
                $data = $_POST['edit_cropped_image'];
                if (preg_match('/^data:image\/(png|jpe?g|webp|gif);base64,/', $data, $m)) {
                    $ext = ($m[1] === 'jpeg') ? 'jpg' : $m[1];
                    $data = preg_replace('/^data:image\/[^;]+;base64,/', '', $data);
                    $decoded = base64_decode($data);
                    if ($decoded !== false && strlen($decoded) < 5 * 1024 * 1024) {
                        $filename = 'announcement_' . time() . '_' . mt_rand(1000,9999) . '.' . $ext;
                        $upload_dir = dirname(__DIR__) . '/assets/images/';
                        if (file_put_contents($upload_dir . $filename, $decoded)) {
                            $banner_image = $filename;
                        }
                    }
                }
            }
            
            if ($banner_image) {
                $stmt = $pdo->prepare("UPDATE announcements SET title = ?, content = ?, banner_image = ?, type = ?, layout = ?, start_date = ?, start_time = ?, end_date = ?, end_time = ? WHERE id = ?");
                $stmt->execute([
                    $_POST['title'], $_POST['content'], $banner_image,
                    $_POST['type'] ?? 'info', $_POST['layout'] ?? 'default',
                    $_POST['start_date'] ?: null, $_POST['start_time'] ?: null,
                    $_POST['end_date'] ?: null, $_POST['end_time'] ?: null,
                    $ann_id
                ]);
            } else {
                $stmt = $pdo->prepare("UPDATE announcements SET title = ?, content = ?, type = ?, layout = ?, start_date = ?, start_time = ?, end_date = ?, end_time = ? WHERE id = ?");
                $stmt->execute([
                    $_POST['title'], $_POST['content'],
                    $_POST['type'] ?? 'info', $_POST['layout'] ?? 'default',
                    $_POST['start_date'] ?: null, $_POST['start_time'] ?: null,
                    $_POST['end_date'] ?: null, $_POST['end_time'] ?: null,
                    $ann_id
                ]);
            }
            $message = "公告已更新";
        }
        elseif ($action == 'delete') {
            $pdo->prepare("DELETE FROM announcements WHERE id = ?")->execute([$_POST['announcement_id']]);
            $message = "公告已刪除";
        }
        elseif ($action == 'toggle') {
            $pdo->prepare("UPDATE announcements SET is_active = NOT is_active WHERE id = ?")->execute([$_POST['announcement_id']]);
            $message = "公告狀態已更新";
        }
        elseif ($action == 'pin_home') {
            // Toggle pin and record timestamp when pinning
            $pdo->prepare("
                UPDATE announcements 
                SET is_pinned_home = NOT is_pinned_home,
                    pinned_at = CASE WHEN is_pinned_home = 0 THEN NOW() ELSE NULL END
                WHERE id = ?
            ")->execute([$_POST['announcement_id']]);
            $message = "首頁置頂狀態已更新";
        }
        elseif ($action == 'add_announcement_type') {
            $pdo->prepare("INSERT INTO announcement_types (name, slug, color, icon, sort_order) VALUES (?, ?, ?, ?, ?)")
                ->execute([$_POST['name'], $_POST['slug'], $_POST['color'] ?? 'blue', $_POST['icon'] ?? 'fa-info-circle', intval($_POST['sort_order'] ?? 0)]);
            $message = "公告分類已新增";
        }
        elseif ($action == 'delete_announcement_type') {
            $pdo->prepare("DELETE FROM announcement_types WHERE id = ?")->execute([$_POST['type_id']]);
            $message = "公告分類已刪除";
        }
    } catch (Exception $e) {
        $error = "操作失敗: " . $e->getMessage();
    }
}

// 讀取公告類型
$announcement_types = [];
try {
    $announcement_types = $pdo->query("SELECT * FROM announcement_types ORDER BY sort_order")->fetchAll();
} catch (Exception $e) {}
// 建立類型快速查詢
$type_map = [];
foreach ($announcement_types as $at) {
    $type_map[$at['slug']] = $at;
}

// 讀取所有公告（置頂的優先，然後按置頂時間越新越上面）
$announcements = $pdo->query("SELECT * FROM announcements ORDER BY is_pinned_home DESC, pinned_at DESC, created_at DESC")->fetchAll();

require_once '../includes/admin_header.php';
?>

<div class="max-w-6xl mx-auto" x-data="{ showForm: false, deleteId: null, showDeleteModal: false }">
    <!-- 頁面標題 -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-8 gap-4">
        <div class="flex items-center gap-4">
            <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-amber-500 to-orange-600 flex items-center justify-center shadow-lg shadow-amber-500/30">
                <i class="fas fa-bullhorn text-2xl text-white"></i>
            </div>
            <div>
                <h1 class="text-2xl font-black text-white">公告管理</h1>
                <p class="text-slate-400 text-sm">在這裡發布、編輯公告，公告會顯示在首頁的九宮格公告區</p>
            </div>
        </div>
        
        <button @click="showForm = !showForm" class="px-6 py-3 rounded-xl bg-gradient-to-r from-amber-500 to-orange-500 text-white font-bold shadow-lg shadow-amber-500/25 hover:shadow-amber-500/40 hover:scale-105 transition-all">
            <i class="fas fa-plus mr-2"></i>新增公告
        </button>
    </div>

    <!-- 訊息提示 -->
    <?php if ($message): ?>
    <div class="mb-6 p-4 rounded-xl bg-green-500/10 border border-green-500/20 text-green-400 flex items-center gap-3">
        <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($message); ?>
    </div>
    <?php endif; ?>
    <?php if ($error): ?>
    <div class="mb-6 p-4 rounded-xl bg-red-500/10 border border-red-500/20 text-red-400 flex items-center gap-3">
        <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
    </div>
    <?php endif; ?>

    <!-- 新增公告表單 -->
    <div x-show="showForm" x-collapse class="mb-8">
        <div class="bg-slate-800/50 rounded-2xl border border-white/10 p-6">
            <h3 class="text-white font-bold mb-1 flex items-center gap-2">
                <i class="fas fa-edit text-amber-400"></i> 發布新公告
            </h3>
            <p class="text-slate-500 text-xs mb-5">填寫完成後點擊「發布」，公告會立即顯示在首頁</p>
            <form method="POST" enctype="multipart/form-data" class="space-y-4">
                <input type="hidden" name="action" value="create">
                
                <div class="grid md:grid-cols-2 gap-4">
                    <div class="md:col-span-2">
                        <label class="block text-sm text-slate-300 mb-2 font-medium">公告標題（學員會看到的大標題）*</label>
                        <input type="text" name="title" required 
                               class="w-full px-4 py-3 rounded-xl bg-slate-900/50 border border-white/10 text-white focus:border-amber-500/50 focus:outline-none"
                               placeholder="例如：春節期間暫停營業通知">
                    </div>
                    
                    <div class="md:col-span-2" x-data="imageCropper()" x-init="init()">
                        <label class="block text-sm text-slate-300 mb-2 font-medium">公告配圖（選填，固定 2:1 比例，800×400px）</label>
                        <input type="hidden" name="cropped_image" :value="croppedData">
                        
                        <!-- 選圖按鈕 + 預覽 -->
                        <div x-show="!croppedData" class="relative">
                            <label class="flex flex-col items-center justify-center w-full h-40 rounded-xl bg-slate-900/50 border-2 border-dashed border-white/10 hover:border-amber-500/30 cursor-pointer transition-colors">
                                <i class="fas fa-cloud-upload-alt text-3xl text-slate-600 mb-2"></i>
                                <span class="text-sm text-slate-400">點擊選擇圖片，選擇後可裁切</span>
                                <span class="text-xs text-slate-600 mt-1">支援 JPG、PNG、WebP、GIF（最終尺寸 800×400）</span>
                                <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="hidden" @change="onFileSelect($event)">
                            </label>
                        </div>
                        
                        <!-- 裁切後預覽 -->
                        <div x-show="croppedData" class="relative">
                            <div class="rounded-xl overflow-hidden border border-white/10 bg-slate-900/50">
                                <img :src="croppedData" class="w-full" style="aspect-ratio:2/1; object-fit:cover;">
                            </div>
                            <div class="flex gap-2 mt-2">
                                <button type="button" @click="croppedData=''" class="px-3 py-1.5 rounded-lg bg-slate-700 text-slate-300 text-xs font-medium hover:bg-slate-600 transition-colors">
                                    <i class="fas fa-trash mr-1"></i>移除圖片
                                </button>
                                <button type="button" @click="reselect()" class="px-3 py-1.5 rounded-lg bg-amber-500/20 text-amber-400 text-xs font-medium hover:bg-amber-500/30 transition-colors">
                                    <i class="fas fa-redo mr-1"></i>重新選擇
                                </button>
                            </div>
                        </div>

                        <!-- 裁切 Modal -->
                        <div x-show="showCropper" x-cloak class="fixed inset-0 z-[200] flex items-center justify-center p-4" @keydown.escape.window="cancelCrop()">
                            <div class="absolute inset-0 bg-black/80 backdrop-blur-sm" @click="cancelCrop()"></div>
                            <div class="relative bg-slate-800 rounded-2xl border border-white/10 w-full max-w-3xl max-h-[90vh] flex flex-col shadow-2xl">
                                <div class="flex items-center justify-between p-5 border-b border-white/10">
                                    <h3 class="text-white font-bold flex items-center gap-2"><i class="fas fa-crop-alt text-amber-400"></i>裁切圖片（2:1 比例）</h3>
                                    <button type="button" @click="cancelCrop()" class="w-8 h-8 rounded-lg bg-slate-700 hover:bg-slate-600 text-slate-400 hover:text-white flex items-center justify-center transition-colors"><i class="fas fa-times"></i></button>
                                </div>
                                <div class="flex-1 overflow-hidden p-4 bg-slate-900/50" style="min-height:300px; max-height:60vh;">
                                    <img id="crop-source" class="max-w-full" style="display:block;">
                                </div>
                                <div class="flex items-center justify-between p-4 border-t border-white/10">
                                    <p class="text-xs text-slate-500"><i class="fas fa-info-circle mr-1"></i>拖曳或調整框選範圍，固定 2:1 比例</p>
                                    <div class="flex gap-2">
                                        <button type="button" @click="cancelCrop()" class="px-5 py-2.5 rounded-xl bg-slate-700 text-slate-300 font-medium hover:bg-slate-600 transition-all text-sm">取消</button>
                                        <button type="button" @click="confirmCrop()" class="px-5 py-2.5 rounded-xl bg-gradient-to-r from-amber-500 to-orange-500 text-white font-bold hover:shadow-lg transition-all text-sm"><i class="fas fa-check mr-1"></i>確認裁切</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="md:col-span-2">
                        <label class="block text-sm text-slate-300 mb-2 font-medium">公告內容（詳細說明）*</label>
                        <textarea name="content" required rows="4"
                                  class="w-full px-4 py-3 rounded-xl bg-slate-900/50 border border-white/10 text-white focus:border-amber-500/50 focus:outline-none resize-none"
                                  placeholder="例如：親愛的學員，春節期間（1/27-2/2）暫停所有課程，2/3 起恢復正常營業。"></textarea>
                    </div>
                    
                    <div>
                        <label class="block text-sm text-slate-300 mb-2 font-medium">公告分類</label>
                        <select name="type" class="w-full px-4 py-3 rounded-xl bg-slate-900/50 border border-white/10 text-white focus:border-amber-500/50 focus:outline-none">
                            <?php foreach ($announcement_types as $at): ?>
                            <option value="<?php echo htmlspecialchars($at['slug']); ?>"><?php echo htmlspecialchars($at['name']); ?></option>
                            <?php endforeach; ?>
                            <?php if (empty($announcement_types)): ?>
                            <option value="info">一般公告</option>
                            <?php endif; ?>
                        </select>
                        <p class="text-xs text-slate-600 mt-1">不同分類會用不同顏色標示，可在「系統設定 → 內容管理」中新增分類</p>
                    </div>
                    <div>
                        <label class="block text-sm text-slate-300 mb-2 font-medium">卡片尺寸</label>
                        <select name="layout" class="w-full px-4 py-3 rounded-xl bg-slate-900/50 border border-white/10 text-white focus:border-amber-500/50 focus:outline-none">
                            <option value="default">標準（佔 1 格）</option>
                            <option value="wide">加寬（佔 2 格，適合有圖片的公告）</option>
                            <option value="banner">全寬（佔整排，適合重大公告）</option>
                        </select>
                        <p class="text-xs text-slate-600 mt-1">決定這則公告在首頁公告區佔多大的版面</p>
                    </div>
                    
                    <div>
                        <label class="block text-sm text-slate-300 mb-2 font-medium">開始顯示日期（選填）</label>
                        <div class="grid grid-cols-2 gap-2">
                            <input type="date" name="start_date" id="ann_start_date"
                                   class="px-3 py-2 rounded-lg bg-slate-900/50 border border-white/10 text-white text-sm focus:border-amber-500/50 focus:outline-none"
                                   placeholder="開始日期">
                            <select name="start_time" class="px-3 py-2 rounded-lg bg-slate-900/50 border border-white/10 text-white text-sm focus:border-amber-500/50 focus:outline-none">
                                <option value="">選擇時間</option>
                                <?php for ($h = 0; $h < 24; $h++): for ($m = 0; $m < 60; $m += 30): ?>
                                    <option value="<?php echo sprintf('%02d:%02d', $h, $m); ?>"><?php echo sprintf('%02d:%02d', $h, $m); ?></option>
                                <?php endfor; endfor; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div>
                        <label class="block text-sm text-slate-300 mb-2 font-medium">結束顯示日期（選填）</label>
                        <div class="grid grid-cols-2 gap-2">
                            <input type="date" name="end_date" id="ann_end_date"
                                   class="px-3 py-2 rounded-lg bg-slate-900/50 border border-white/10 text-white text-sm focus:border-amber-500/50 focus:outline-none"
                                   placeholder="結束日期">
                            <select name="end_time" class="px-3 py-2 rounded-lg bg-slate-900/50 border border-white/10 text-white text-sm focus:border-amber-500/50 focus:outline-none">
                                <option value="">選擇時間</option>
                                <?php for ($h = 0; $h < 24; $h++): for ($m = 0; $m < 60; $m += 30): ?>
                                    <option value="<?php echo sprintf('%02d:%02d', $h, $m); ?>"><?php echo sprintf('%02d:%02d', $h, $m); ?></option>
                                <?php endfor; endfor; ?>
                            </select>
                        </div>
                    </div>
                </div>
                
                <p class="text-xs text-slate-600"><i class="fas fa-info-circle mr-1"></i>不填日期 = 立即顯示且不會自動下架。填了結束日期的話，到期後公告會自動隱藏。</p>
                
                <div class="flex gap-3 pt-4">
                    <button type="submit" class="px-6 py-3 rounded-xl bg-gradient-to-r from-amber-500 to-orange-500 text-white font-bold hover:shadow-lg transition-all">
                        <i class="fas fa-paper-plane mr-2"></i>發布公告
                    </button>
                    <button type="button" @click="showForm = false" class="px-6 py-3 rounded-xl bg-slate-700 text-slate-300 font-medium hover:bg-slate-600 transition-all">
                        取消
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- 公告列表 -->
    <div class="space-y-4">
        <?php if (empty($announcements)): ?>
        <div class="bg-slate-800/30 rounded-2xl border border-white/5 py-16 text-center">
            <div class="w-20 h-20 rounded-full bg-slate-700/50 flex items-center justify-center text-slate-500 mx-auto mb-4">
                <i class="fas fa-bullhorn text-4xl"></i>
            </div>
            <h3 class="text-xl font-bold text-white mb-2">尚無公告</h3>
            <p class="text-slate-400">點擊上方按鈕新增第一則公告</p>
        </div>
        <?php else: ?>
        <?php foreach ($announcements as $ann): 
            $fallback_colors = [
                'info' => ['bg' => 'blue', 'icon' => 'fa-info-circle'],
                'success' => ['bg' => 'emerald', 'icon' => 'fa-check-circle'],
                'warning' => ['bg' => 'amber', 'icon' => 'fa-exclamation-triangle'],
                'danger' => ['bg' => 'red', 'icon' => 'fa-exclamation-circle'],
            ];
            if (isset($type_map[$ann['type']])) {
                $tm = $type_map[$ann['type']];
                $color_to_bg = ['blue'=>'blue','green'=>'emerald','amber'=>'amber','red'=>'red','purple'=>'purple','orange'=>'orange','pink'=>'pink'];
                $type = ['bg' => $color_to_bg[$tm['color']] ?? 'blue', 'icon' => $tm['icon'] ?? 'fa-info-circle'];
            } else {
                $type = $fallback_colors[$ann['type']] ?? $fallback_colors['info'];
            }
            $is_active = $ann['is_active'];
            
            // 檢查日期範圍（含時間）
            $now = date('Y-m-d H:i:s');
            $start_datetime = $ann['start_date'] ? ($ann['start_date'] . ' ' . ($ann['start_time'] ?: '00:00:00')) : null;
            $end_datetime = $ann['end_date'] ? ($ann['end_date'] . ' ' . ($ann['end_time'] ?: '23:59:59')) : null;
            
            $is_expired = false;
            $not_yet_active = false;
            if ($start_datetime && $now < $start_datetime) $not_yet_active = true;
            if ($end_datetime && $now > $end_datetime) $is_expired = true;
        ?>
        <div class="bg-slate-800/30 rounded-2xl border border-white/5 overflow-hidden hover:border-<?php echo $type['bg']; ?>-500/30 transition-all group" x-data="{ editing: false }">
            <!-- 顯示模式 -->
            <div x-show="!editing" class="flex flex-col md:flex-row">
                <!-- 狀態指示條 -->
                <div class="w-full md:w-1.5 bg-<?php echo $type['bg']; ?>-500 <?php echo !$is_active ? 'opacity-30' : ''; ?>"></div>
                
                <div class="flex-1 p-5">
                    <div class="flex flex-col md:flex-row md:items-start justify-between gap-4">
                        <!-- 公告內容 -->
                        <div class="flex items-start gap-4 flex-1">
                            <div class="w-12 h-12 rounded-xl bg-<?php echo $type['bg']; ?>-500/20 text-<?php echo $type['bg']; ?>-400 flex items-center justify-center flex-shrink-0 <?php echo !$is_active ? 'opacity-50' : ''; ?>">
                                <i class="fas <?php echo $type['icon']; ?> text-xl"></i>
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center gap-2 mb-1">
                                    <?php if (!empty($ann['is_pinned_home'])): ?>
                                    <i class="fas fa-home text-amber-400 text-sm" title="首頁置頂"></i>
                                    <?php endif; ?>
                                    <h3 class="text-white font-bold <?php echo !$is_active ? 'opacity-50' : ''; ?>"><?php echo htmlspecialchars($ann['title']); ?></h3>
                                    <?php if (!$is_active): ?>
                                    <span class="px-2 py-0.5 rounded-full bg-slate-700 text-slate-400 text-[10px] font-bold">已停用</span>
                                    <?php elseif ($is_expired): ?>
                                    <span class="px-2 py-0.5 rounded-full bg-red-500/20 text-red-400 text-[10px] font-bold">已過期</span>
                                    <?php elseif ($not_yet_active): ?>
                                    <span class="px-2 py-0.5 rounded-full bg-slate-700 text-slate-400 text-[10px] font-bold">尚未開始</span>
                                    <?php else: ?>
                                    <span class="px-2 py-0.5 rounded-full bg-<?php echo $type['bg']; ?>-500/20 text-<?php echo $type['bg']; ?>-400 text-[10px] font-bold">顯示中</span>
                                    <?php endif; ?>
                                </div>
                                <p class="text-slate-400 text-sm mb-2 <?php echo !$is_active ? 'opacity-50' : ''; ?>"><?php echo nl2br(htmlspecialchars($ann['content'])); ?></p>
                                <?php if ($ann['banner_image']): ?>
                                <div class="mb-2">
                                    <img src="/assets/images/<?php echo htmlspecialchars($ann['banner_image']); ?>" class="rounded-lg max-h-24 object-cover opacity-70">
                                </div>
                                <?php endif; ?>
                                <div class="flex items-center gap-4 text-xs text-slate-500">
                                    <span><i class="fas fa-clock mr-1"></i><?php echo date('Y/m/d H:i', strtotime($ann['created_at'])); ?></span>
                                    <?php if ($ann['start_date'] || $ann['end_date']): ?>
                                    <span><i class="fas fa-calendar mr-1"></i><?php echo $ann['start_date'] ?: '無限制'; ?> ~ <?php echo $ann['end_date'] ?: '無限制'; ?></span>
                                    <?php endif; ?>
                                    <span class="text-slate-600">布局：<?php echo ['default'=>'標準','wide'=>'加寬','banner'=>'全寬'][$ann['layout']] ?? $ann['layout']; ?></span>
                                </div>
                            </div>
                        </div>
                        
                        <!-- 操作按鈕 -->
                        <div class="flex items-center gap-2">
                            <button @click="editing = true" class="w-10 h-10 rounded-xl bg-blue-500/10 text-blue-400 hover:bg-blue-500/20 flex items-center justify-center transition-all" title="編輯">
                                <i class="fas fa-pen"></i>
                            </button>
                            <form method="POST" class="inline">
                                <input type="hidden" name="action" value="pin_home">
                                <input type="hidden" name="announcement_id" value="<?php echo $ann['id']; ?>">
                                <button type="submit" class="w-10 h-10 rounded-xl <?php echo !empty($ann['is_pinned_home']) ? 'bg-amber-500/20 text-amber-400 hover:bg-amber-500/30' : 'bg-slate-700/50 text-slate-400 hover:bg-slate-700'; ?> flex items-center justify-center transition-all" title="<?php echo !empty($ann['is_pinned_home']) ? '取消首頁置頂' : '置頂於首頁'; ?>">
                                    <i class="fas fa-home"></i>
                                </button>
                            </form>
                            <form method="POST" class="inline">
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="announcement_id" value="<?php echo $ann['id']; ?>">
                                <button type="submit" class="w-10 h-10 rounded-xl <?php echo $is_active ? 'bg-emerald-500/20 text-emerald-400 hover:bg-emerald-500/30' : 'bg-slate-700/50 text-slate-400 hover:bg-slate-700'; ?> flex items-center justify-center transition-all" title="<?php echo $is_active ? '停用' : '啟用'; ?>">
                                    <i class="fas fa-<?php echo $is_active ? 'eye' : 'eye-slash'; ?>"></i>
                                </button>
                            </form>
                            <button @click="deleteId = <?php echo $ann['id']; ?>; showDeleteModal = true" 
                                    class="w-10 h-10 rounded-xl bg-red-500/10 text-red-400 hover:bg-red-500/20 flex items-center justify-center transition-all" title="刪除">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <!-- 編輯模式 -->
            <div x-show="editing" x-cloak class="p-5">
                <div class="flex items-center gap-2 mb-4 text-blue-400 text-sm font-bold">
                    <i class="fas fa-pen"></i>編輯公告
                </div>
                <form method="POST" class="space-y-4">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="announcement_id" value="<?php echo $ann['id']; ?>">
                    <input type="hidden" name="edit_cropped_image" value="">
                    
                    <div>
                        <label class="block text-sm text-slate-300 mb-1 font-medium">公告標題 *</label>
                        <input type="text" name="title" required value="<?php echo htmlspecialchars($ann['title']); ?>"
                               class="w-full px-4 py-2.5 rounded-xl bg-slate-900/50 border border-white/10 text-white focus:border-blue-500/50 focus:outline-none text-sm">
                    </div>
                    
                    <div>
                        <label class="block text-sm text-slate-300 mb-1 font-medium">公告內容 *</label>
                        <textarea name="content" required rows="3"
                                  class="w-full px-4 py-2.5 rounded-xl bg-slate-900/50 border border-white/10 text-white focus:border-blue-500/50 focus:outline-none resize-none text-sm"><?php echo htmlspecialchars($ann['content']); ?></textarea>
                    </div>
                    
                    <div class="grid md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm text-slate-300 mb-1 font-medium">公告分類</label>
                            <select name="type" class="w-full px-3 py-2 rounded-xl bg-slate-900/50 border border-white/10 text-white text-sm focus:border-blue-500/50 focus:outline-none">
                                <?php foreach ($announcement_types as $at): ?>
                                <option value="<?php echo htmlspecialchars($at['slug']); ?>" <?php echo $ann['type'] === $at['slug'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($at['name']); ?></option>
                                <?php endforeach; ?>
                                <?php if (empty($announcement_types)): ?>
                                <option value="info">一般公告</option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm text-slate-300 mb-1 font-medium">卡片尺寸</label>
                            <select name="layout" class="w-full px-3 py-2 rounded-xl bg-slate-900/50 border border-white/10 text-white text-sm focus:border-blue-500/50 focus:outline-none">
                                <option value="default" <?php echo $ann['layout'] === 'default' ? 'selected' : ''; ?>>標準（佔 1 格）</option>
                                <option value="wide" <?php echo $ann['layout'] === 'wide' ? 'selected' : ''; ?>>加寬（佔 2 格）</option>
                                <option value="banner" <?php echo $ann['layout'] === 'banner' ? 'selected' : ''; ?>>全寬（佔整排）</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="grid md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm text-slate-300 mb-1 font-medium">開始顯示日期</label>
                            <div class="grid grid-cols-2 gap-2">
                                <input type="date" name="start_date" value="<?php echo $ann['start_date'] ?? ''; ?>"
                                       class="px-3 py-2 rounded-lg bg-slate-900/50 border border-white/10 text-white text-sm focus:border-blue-500/50 focus:outline-none">
                                <select name="start_time" class="px-3 py-2 rounded-lg bg-slate-900/50 border border-white/10 text-white text-sm focus:border-blue-500/50 focus:outline-none">
                                    <option value="">選擇時間</option>
                                    <?php for ($h = 0; $h < 24; $h++): for ($m = 0; $m < 60; $m += 30): 
                                        $tv = sprintf('%02d:%02d', $h, $m);
                                    ?>
                                    <option value="<?php echo $tv; ?>" <?php echo (isset($ann['start_time']) && substr($ann['start_time'],0,5) === $tv) ? 'selected' : ''; ?>><?php echo $tv; ?></option>
                                    <?php endfor; endfor; ?>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm text-slate-300 mb-1 font-medium">結束顯示日期</label>
                            <div class="grid grid-cols-2 gap-2">
                                <input type="date" name="end_date" value="<?php echo $ann['end_date'] ?? ''; ?>"
                                       class="px-3 py-2 rounded-lg bg-slate-900/50 border border-white/10 text-white text-sm focus:border-blue-500/50 focus:outline-none">
                                <select name="end_time" class="px-3 py-2 rounded-lg bg-slate-900/50 border border-white/10 text-white text-sm focus:border-blue-500/50 focus:outline-none">
                                    <option value="">選擇時間</option>
                                    <?php for ($h = 0; $h < 24; $h++): for ($m = 0; $m < 60; $m += 30): 
                                        $tv = sprintf('%02d:%02d', $h, $m);
                                    ?>
                                    <option value="<?php echo $tv; ?>" <?php echo (isset($ann['end_time']) && substr($ann['end_time'],0,5) === $tv) ? 'selected' : ''; ?>><?php echo $tv; ?></option>
                                    <?php endfor; endfor; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="flex gap-3 pt-2">
                        <button type="submit" class="px-5 py-2.5 rounded-xl bg-blue-500 text-white font-bold text-sm hover:bg-blue-600 transition-all">
                            <i class="fas fa-save mr-1"></i>儲存修改
                        </button>
                        <button type="button" @click="editing = false" class="px-5 py-2.5 rounded-xl bg-slate-700 text-slate-300 font-medium text-sm hover:bg-slate-600 transition-all">
                            取消
                        </button>
                    </div>
                </form>
            </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- 公告分類管理 -->
    <div class="mt-12" x-data="{ showTypes: false }">
        <div class="glass-card rounded-2xl overflow-hidden">
            <!-- 標題列 -->
            <button type="button" @click="showTypes = !showTypes" class="w-full flex items-center justify-between px-6 py-4 bg-purple-500/5 hover:bg-purple-500/10 transition-colors cursor-pointer">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-purple-500/20 flex items-center justify-center">
                        <i class="fas fa-tags text-purple-400"></i>
                    </div>
                    <div class="text-left">
                        <h2 class="text-white font-bold text-sm">公告分類管理</h2>
                        <p class="text-slate-500 text-xs">共 <?php echo count($announcement_types); ?> 種分類</p>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <!-- 快速預覽標籤 -->
                    <div class="hidden md:flex flex-wrap gap-1.5">
                        <?php foreach (array_slice($announcement_types, 0, 5) as $at):
                            $at_colors = ['blue'=>'blue','green'=>'emerald','amber'=>'amber','red'=>'red','purple'=>'purple'];
                            $c = $at_colors[$at['color']] ?? 'blue';
                        ?>
                        <span class="px-2 py-0.5 rounded-full bg-<?php echo $c; ?>-500/10 text-<?php echo $c; ?>-400 text-[11px] font-medium"><?php echo htmlspecialchars($at['name']); ?></span>
                        <?php endforeach; ?>
                        <?php if (count($announcement_types) > 5): ?>
                        <span class="px-2 py-0.5 rounded-full bg-slate-500/10 text-slate-400 text-[11px]">+<?php echo count($announcement_types) - 5; ?></span>
                        <?php endif; ?>
                    </div>
                    <i class="fas fa-chevron-down text-slate-500 text-xs transition-transform" :class="showTypes && 'rotate-180'"></i>
                </div>
            </button>

            <!-- 展開的管理區 -->
            <div x-show="showTypes" x-collapse>
                <div class="border-t border-white/5 p-6 space-y-5">
                    <!-- 目前分類列表 -->
                    <?php if (!empty($announcement_types)): ?>
                    <div>
                        <h4 class="text-xs text-slate-500 font-medium mb-3">目前的分類</h4>
                        <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-2">
                            <?php foreach ($announcement_types as $at):
                                $at_colors = ['blue'=>'blue','green'=>'emerald','amber'=>'amber','red'=>'red','purple'=>'purple'];
                                $c = $at_colors[$at['color']] ?? 'blue';
                            ?>
                            <div class="group flex items-center justify-between p-3 rounded-xl bg-<?php echo $c; ?>-500/5 border border-<?php echo $c; ?>-500/10 hover:border-<?php echo $c; ?>-500/30 transition-colors">
                                <div class="flex items-center gap-2.5">
                                    <div class="w-7 h-7 rounded-lg bg-<?php echo $c; ?>-500/20 text-<?php echo $c; ?>-400 flex items-center justify-center flex-shrink-0">
                                        <i class="fas <?php echo $at['icon']; ?> text-xs"></i>
                                    </div>
                                    <div>
                                        <span class="text-sm text-white font-medium"><?php echo htmlspecialchars($at['name']); ?></span>
                                        <span class="text-[11px] text-slate-600 ml-1.5"><?php echo htmlspecialchars($at['slug']); ?></span>
                                    </div>
                                </div>
                                <form method="POST" onsubmit="return confirm('確定要刪除「<?php echo addslashes(htmlspecialchars($at['name'])); ?>」分類嗎？');" class="opacity-0 group-hover:opacity-100 transition-opacity">
                                    <input type="hidden" name="action" value="delete_announcement_type">
                                    <input type="hidden" name="type_id" value="<?php echo $at['id']; ?>">
                                    <button type="submit" class="w-7 h-7 rounded-lg bg-red-500/0 hover:bg-red-500/20 text-slate-500 hover:text-red-400 flex items-center justify-center transition-all"><i class="fas fa-times text-xs"></i></button>
                                </form>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- 新增分類 -->
                    <div class="p-4 rounded-xl bg-slate-900/30 border border-dashed border-white/10">
                        <h4 class="text-xs text-slate-400 font-bold mb-3 flex items-center gap-2"><i class="fas fa-plus-circle text-purple-400"></i>新增一種分類</h4>
                        <form method="POST" class="flex flex-wrap items-end gap-3">
                            <input type="hidden" name="action" value="add_announcement_type">
                            <input type="hidden" name="icon" value="fa-info-circle">
                            <div class="flex-1 min-w-[140px]">
                                <label class="text-[11px] text-slate-500 block mb-1">分類名稱</label>
                                <input type="text" name="name" required placeholder="課程異動" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm">
                            </div>
                            <div class="flex-1 min-w-[120px]">
                                <label class="text-[11px] text-slate-500 block mb-1">英文代碼</label>
                                <input type="text" name="slug" required placeholder="schedule" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" pattern="[a-z0-9_-]+" title="小寫英文、數字、底線">
                            </div>
                            <div class="w-28">
                                <label class="text-[11px] text-slate-500 block mb-1">標籤顏色</label>
                                <select name="color" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm">
                                    <option value="blue">藍色</option>
                                    <option value="green">綠色</option>
                                    <option value="amber">橘色</option>
                                    <option value="red">紅色</option>
                                    <option value="purple">紫色</option>
                                </select>
                            </div>
                            <button type="submit" class="px-4 py-2 rounded-lg bg-purple-500/20 text-purple-400 hover:bg-purple-500/30 text-sm font-bold transition-colors flex items-center gap-1.5">
                                <i class="fas fa-plus text-xs"></i>新增
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- 刪除確認 Modal -->
    <div x-show="showDeleteModal" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center p-4"
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100">
        <div class="absolute inset-0 bg-black/70 backdrop-blur-sm" @click="showDeleteModal = false"></div>
        <div class="relative bg-slate-800 rounded-2xl border border-white/10 p-6 max-w-md w-full shadow-2xl"
             x-transition:enter="transition ease-out duration-300"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100">
            <div class="text-center">
                <div class="w-16 h-16 rounded-full bg-red-500/20 flex items-center justify-center text-red-400 mx-auto mb-4">
                    <i class="fas fa-trash text-2xl"></i>
                </div>
                <h3 class="text-xl font-bold text-white mb-2">確認刪除公告？</h3>
                <p class="text-slate-400 mb-6">此操作無法復原</p>
                <div class="flex gap-3 justify-center">
                    <button @click="showDeleteModal = false" class="px-6 py-3 rounded-xl bg-slate-700 text-slate-300 font-medium hover:bg-slate-600 transition-all">
                        取消
                    </button>
                    <form method="POST" class="inline">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="announcement_id" :value="deleteId">
                        <button type="submit" class="px-6 py-3 rounded-xl bg-red-500 text-white font-bold hover:bg-red-600 transition-all">
                            <i class="fas fa-trash mr-2"></i>確認刪除
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Cropper.js -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.js"></script>
<script>
function imageCropper() {
    return {
        showCropper: false,
        croppedData: '',
        cropper: null,
        fileInput: null,

        init() {
            this.fileInput = this.$el.querySelector('input[type="file"]');
        },

        onFileSelect(e) {
            const file = e.target.files[0];
            if (!file) return;
            const allowed = ['image/jpeg','image/png','image/webp','image/gif'];
            if (!allowed.includes(file.type)) {
                alert('僅支援 JPG、PNG、WebP、GIF 格式');
                return;
            }
            const reader = new FileReader();
            reader.onload = (ev) => {
                const img = document.getElementById('crop-source');
                img.src = ev.target.result;
                this.showCropper = true;
                this.$nextTick(() => {
                    if (this.cropper) this.cropper.destroy();
                    this.cropper = new Cropper(img, {
                        aspectRatio: 2 / 1,
                        viewMode: 1,
                        dragMode: 'move',
                        autoCropArea: 1,
                        responsive: true,
                        background: false,
                        guides: true,
                        highlight: false,
                        cropBoxResizable: true,
                        cropBoxMovable: true,
                    });
                });
            };
            reader.readAsDataURL(file);
        },

        confirmCrop() {
            if (!this.cropper) return;
            const canvas = this.cropper.getCroppedCanvas({
                width: 800,
                height: 400,
                imageSmoothingQuality: 'high',
            });
            this.croppedData = canvas.toDataURL('image/jpeg', 0.9);
            this.closeCropper();
        },

        cancelCrop() {
            this.closeCropper();
        },

        closeCropper() {
            this.showCropper = false;
            if (this.cropper) {
                this.cropper.destroy();
                this.cropper = null;
            }
            if (this.fileInput) this.fileInput.value = '';
        },

        reselect() {
            this.croppedData = '';
            this.$nextTick(() => {
                if (this.fileInput) this.fileInput.click();
            });
        }
    };
}

// 日期範圍驗證：結束日期不能早於開始日期
const annStartDate = document.getElementById('ann_start_date');
const annEndDate = document.getElementById('ann_end_date');
if (annStartDate && annEndDate) {
    annStartDate.addEventListener('change', function() {
        if (this.value) {
            annEndDate.min = this.value;
            if (annEndDate.value && annEndDate.value < this.value) {
                annEndDate.value = this.value;
            }
        }
    });
    annEndDate.addEventListener('change', function() {
        if (annStartDate.value && this.value && this.value < annStartDate.value) {
            alert('結束日期不能早於開始日期');
            this.value = annStartDate.value;
        }
    });
    if (annStartDate.value) {
        annEndDate.min = annStartDate.value;
    }
}
</script>

<?php require_once '../includes/admin_footer.php'; ?>
