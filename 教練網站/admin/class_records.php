<?php
require_once '../config.php';
requireRole('admin');

$page_title = '課程紀錄';
$message = '';
$error = '';

// 處理刪除請求
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_booking_id'])) {
    $booking_id = intval($_POST['delete_booking_id']);
    try {
        $pdo->beginTransaction();
        // 刪除交易紀錄
        $pdo->prepare("DELETE FROM transactions WHERE booking_id = ?")->execute([$booking_id]);
        // 刪除預約紀錄
        $pdo->prepare("DELETE FROM bookings WHERE id = ?")->execute([$booking_id]);
        $pdo->commit();
        $message = "課程紀錄已刪除";
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = "刪除失敗: " . $e->getMessage();
    }
}

// 處理匯出
if (isset($_GET['export']) && $_GET['export'] == 'excel') {
    require_once '../includes/excel_export.php';
    
    $filter_coach = isset($_GET['coach']) ? intval($_GET['coach']) : 0;
    $filter_month = isset($_GET['month']) ? $_GET['month'] : date('Y-m');
    $filter_student = isset($_GET['student']) ? trim($_GET['student']) : '';
    
    $sql = "
        SELECT b.*, b.signature_img, b.class_photo_img, b.coach_note, b.completed_at,
               s.start_time, s.end_time, s.duration_hours,
               u.name as student_name, u.nickname as student_nickname, u.phone as student_phone,
               c.name as coach_name, c.nickname as coach_nickname,
               v.name as venue_name, v.region,
               t.total_revenue, t.coach_fee, t.venue_cost, t.light_cost, t.company_profit
        FROM bookings b
        JOIN schedules s ON b.schedule_id = s.id
        JOIN users u ON b.student_id = u.id
        JOIN users c ON s.coach_id = c.id
        JOIN venues v ON s.venue_id = v.id
        LEFT JOIN transactions t ON b.id = t.booking_id
        WHERE b.status = 'completed'
        AND DATE_FORMAT(s.start_time, '%Y-%m') = ?
    ";
    $params = [$filter_month];
    
    if ($filter_coach) {
        $sql .= " AND s.coach_id = ?";
        $params[] = $filter_coach;
    }
    if ($filter_student) {
        $sql .= " AND (u.name LIKE ? OR u.nickname LIKE ?)";
        $params[] = "%$filter_student%";
        $params[] = "%$filter_student%";
    }
    
    $sql .= " ORDER BY b.completed_at DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $records = $stmt->fetchAll();
    
    // 準備匯出資料
    $fieldMap = [
        'id' => '課程編號',
        'student_name' => '學員姓名',
        'student_phone' => '學員電話',
        'coach_name' => '教練姓名',
        'venue_name' => '場地名稱',
        'region' => '地區',
        'start_time' => '上課時間',
        'end_time' => '下課時間',
        'duration_hours' => '時數',
        'credits_deducted' => '扣除點數',
        'total_revenue' => '總收入',
        'venue_cost' => '場地費',
        'light_cost' => '燈光費',
        'coach_fee' => '教練費',
        'company_profit' => '公司利潤',
        'coach_note' => '教練備註',
        'completed_at' => '完成時間',
    ];
    
    $transformer = function($field, $value, $record) {
        if ($field == 'student_phone') {
            return excelText($value);
        }
        if (in_array($field, ['credits_deducted', 'total_revenue', 'venue_cost', 'light_cost', 'coach_fee', 'company_profit'])) {
            return formatMoney($value);
        }
        if (in_array($field, ['start_time', 'end_time', 'completed_at'])) {
            return $value ? date('Y-m-d H:i', strtotime($value)) : '';
        }
        return $value;
    };
    
    $exportData = prepareExportData($records, $fieldMap, $transformer);
    exportToExcel($exportData['data'], $exportData['headers'], '課程紀錄_' . $filter_month);
}

require_once '../includes/admin_header.php';

$filter_coach = isset($_GET['coach']) ? intval($_GET['coach']) : 0;
$filter_month = isset($_GET['month']) ? $_GET['month'] : date('Y-m');
$filter_student = isset($_GET['student']) ? trim($_GET['student']) : '';
$view_mode = isset($_GET['view']) ? $_GET['view'] : 'grid';

$coaches = $pdo->query("SELECT u.id, u.name, u.nickname FROM users u WHERE u.role = 'coach' AND u.is_active = 1 ORDER BY u.name")->fetchAll();

$sql = "
    SELECT b.*, b.signature_img, b.class_photo_img, b.coach_note, b.completed_at,
           s.start_time, s.end_time, s.duration_hours,
           u.name as student_name, u.nickname as student_nickname, u.avatar as student_avatar, u.phone as student_phone,
           c.name as coach_name, c.nickname as coach_nickname, c.avatar as coach_avatar,
           v.name as venue_name, v.region,
           t.total_revenue, t.coach_fee, t.venue_cost, t.company_profit
    FROM bookings b
    JOIN schedules s ON b.schedule_id = s.id
    JOIN users u ON b.student_id = u.id
    JOIN users c ON s.coach_id = c.id
    JOIN venues v ON s.venue_id = v.id
    LEFT JOIN transactions t ON b.id = t.booking_id
    WHERE b.status = 'completed'
    AND DATE_FORMAT(s.start_time, '%Y-%m') = ?
";
$params = [$filter_month];

if ($filter_coach) {
    $sql .= " AND s.coach_id = ?";
    $params[] = $filter_coach;
}
if ($filter_student) {
    $sql .= " AND (u.name LIKE ? OR u.nickname LIKE ?)";
    $params[] = "%$filter_student%";
    $params[] = "%$filter_student%";
}

$sql .= " ORDER BY b.completed_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$records = $stmt->fetchAll();

$regions = $REGIONS;

// 統計
$total_classes = count($records);
$total_hours = array_sum(array_column($records, 'duration_hours'));
$with_signature = count(array_filter($records, fn($r) => !empty($r['signature_img'])));
$with_photo = count(array_filter($records, fn($r) => !empty($r['class_photo_img'])));
$unique_students = count(array_unique(array_column($records, 'student_id')));

// 月份選項
$months = [];
for ($i = 0; $i < 12; $i++) {
    $m = date('Y-m', strtotime("-$i months"));
    $months[$m] = date('Y年n月', strtotime("-$i months"));
}
?>

<div class="container py-6 max-w-7xl mx-auto" x-data="{ 
    showImageModal: false, 
    modalImage: '', 
    modalTitle: '',
    showDeleteModal: false,
    deleteId: null,
    deleteName: '',
    viewMode: '<?php echo $view_mode; ?>'
}">
    
    <?php if ($message): ?>
    <div class="mb-4 p-4 rounded-xl bg-green-500/10 border border-green-500/20 text-green-400 flex items-center gap-3 animate-pulse">
        <i class="fas fa-check-circle text-xl"></i> <?php echo htmlspecialchars($message); ?>
    </div>
    <?php endif; ?>
    <?php if ($error): ?>
    <div class="mb-4 p-4 rounded-xl bg-red-500/10 border border-red-500/20 text-red-400 flex items-center gap-3">
        <i class="fas fa-exclamation-circle text-xl"></i> <?php echo htmlspecialchars($error); ?>
    </div>
    <?php endif; ?>

    <!-- 頂部工具列 -->
    <div class="flex flex-col lg:flex-row gap-4 mb-6">
        <!-- 左側：標題與統計 -->
        <div class="flex-1">
            <div class="flex items-center gap-4 mb-4">
                <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-purple-500 to-indigo-600 flex items-center justify-center shadow-lg shadow-purple-500/30">
                    <i class="fas fa-file-signature text-2xl text-white"></i>
                </div>
                <div>
                    <h1 class="text-2xl font-black text-white">課程紀錄管理</h1>
                    <p class="text-slate-400 text-sm">查看、管理已完成課程的簽名與照片</p>
                </div>
            </div>
            
            <!-- 快速統計 -->
            <div class="grid grid-cols-5 gap-2">
                <div class="bg-slate-800/50 rounded-xl p-3 border border-white/5 text-center">
                    <div class="text-2xl font-black text-white"><?php echo $total_classes; ?></div>
                    <div class="text-[10px] text-slate-500 uppercase tracking-wider">課程</div>
                </div>
                <div class="bg-slate-800/50 rounded-xl p-3 border border-white/5 text-center">
                    <div class="text-2xl font-black text-blue-400"><?php echo number_format($total_hours, 1); ?></div>
                    <div class="text-[10px] text-slate-500 uppercase tracking-wider">總時數</div>
                </div>
                <div class="bg-slate-800/50 rounded-xl p-3 border border-white/5 text-center">
                    <div class="text-2xl font-black text-cyan-400"><?php echo $unique_students; ?></div>
                    <div class="text-[10px] text-slate-500 uppercase tracking-wider">學員數</div>
                </div>
                <div class="bg-slate-800/50 rounded-xl p-3 border border-white/5 text-center">
                    <div class="text-2xl font-black text-green-400"><?php echo $with_signature; ?></div>
                    <div class="text-[10px] text-slate-500 uppercase tracking-wider">簽名</div>
                </div>
                <div class="bg-slate-800/50 rounded-xl p-3 border border-white/5 text-center">
                    <div class="text-2xl font-black text-purple-400"><?php echo $with_photo; ?></div>
                    <div class="text-[10px] text-slate-500 uppercase tracking-wider">照片</div>
                </div>
            </div>
        </div>
        
        <!-- 右側：篩選器 -->
        <div class="lg:w-96">
            <form method="GET" class="bg-slate-800/30 rounded-2xl p-4 border border-white/5 space-y-3">
                <div class="flex gap-2">
                    <div class="flex-1">
                        <select name="month" onchange="this.form.submit()" class="w-full bg-slate-900/50 border-slate-700 rounded-xl text-white text-sm py-2.5">
                            <?php foreach ($months as $m => $label): ?>
                            <option value="<?php echo $m; ?>" <?php echo $filter_month == $m ? 'selected' : ''; ?>><?php echo $label; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="flex-1">
                        <select name="coach" onchange="this.form.submit()" class="w-full bg-slate-900/50 border-slate-700 rounded-xl text-white text-sm py-2.5">
                            <option value="">全部教練</option>
                            <?php foreach ($coaches as $c): ?>
                            <option value="<?php echo $c['id']; ?>" <?php echo $filter_coach == $c['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($c['nickname'] ?: $c['name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="relative">
                    <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-500 text-sm"></i>
                    <input type="text" name="student" value="<?php echo htmlspecialchars($filter_student); ?>" 
                           placeholder="搜尋學員姓名..."
                           class="w-full bg-slate-900/50 border-slate-700 rounded-xl text-white text-sm py-2.5 pl-10">
                </div>
                <a href="?export=excel&month=<?php echo $filter_month; ?><?php echo $filter_coach ? '&coach='.$filter_coach : ''; ?><?php echo $filter_student ? '&student='.urlencode($filter_student) : ''; ?>" 
                   class="w-full bg-green-500/10 hover:bg-green-500/20 border border-green-500/20 text-green-400 rounded-xl py-2.5 text-sm font-bold transition-all flex items-center justify-center gap-2">
                    <i class="fas fa-file-excel"></i>
                    匯出 Excel
                </a>
                <input type="hidden" name="view" :value="viewMode">
            </form>
        </div>
    </div>

    <!-- 視圖切換 -->
    <div class="flex items-center justify-between mb-4">
        <div class="text-sm text-slate-400">
            共 <span class="text-white font-bold"><?php echo $total_classes; ?></span> 筆紀錄
        </div>
        <div class="flex gap-1 bg-slate-800/50 p-1 rounded-xl">
            <button @click="viewMode = 'grid'" :class="viewMode === 'grid' ? 'bg-accent text-white' : 'text-slate-400 hover:text-white'" class="px-3 py-1.5 rounded-lg text-xs font-bold transition-all">
                <i class="fas fa-th-large"></i>
            </button>
            <button @click="viewMode = 'table'" :class="viewMode === 'table' ? 'bg-accent text-white' : 'text-slate-400 hover:text-white'" class="px-3 py-1.5 rounded-lg text-xs font-bold transition-all">
                <i class="fas fa-list"></i>
            </button>
        </div>
    </div>

    <!-- Grid 視圖 -->
    <div x-show="viewMode === 'grid'" class="grid md:grid-cols-2 xl:grid-cols-3 gap-4">
        <?php foreach ($records as $r): ?>
        <div class="group bg-slate-800/30 rounded-2xl border border-white/5 overflow-hidden hover:border-accent/30 transition-all hover:shadow-lg hover:shadow-accent/5">
            <!-- 頂部：學員資訊 -->
            <div class="p-4 border-b border-white/5">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <?php if ($r['student_avatar']): ?>
                            <img src="/assets/images/<?php echo htmlspecialchars($r['student_avatar']); ?>" class="w-10 h-10 rounded-xl object-cover">
                        <?php else: ?>
                            <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-slate-600 to-slate-700 flex items-center justify-center text-slate-400">
                                <i class="fas fa-user"></i>
                            </div>
                        <?php endif; ?>
                        <div>
                            <h3 class="font-bold text-white text-sm"><?php echo htmlspecialchars($r['student_nickname'] ?: $r['student_name']); ?></h3>
                            <div class="text-xs text-slate-500"><?php echo date('m/d H:i', strtotime($r['start_time'])); ?></div>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-bold text-blue-400"><?php echo $r['duration_hours']; ?>小時</span>
                        <button @click="showDeleteModal = true; deleteId = <?php echo $r['id']; ?>; deleteName = '<?php echo htmlspecialchars($r['student_nickname'] ?: $r['student_name'], ENT_QUOTES); ?>'" 
                                class="opacity-0 group-hover:opacity-100 w-7 h-7 rounded-lg bg-red-500/10 text-red-400 hover:bg-red-500 hover:text-white transition-all flex items-center justify-center">
                            <i class="fas fa-trash text-xs"></i>
                        </button>
                    </div>
                </div>
            </div>
            
            <!-- 中間：簽名與照片 -->
            <div class="p-4 grid grid-cols-2 gap-3">
                <!-- 簽名 -->
                <div>
                    <div class="text-[10px] text-slate-500 uppercase font-bold mb-1.5">簽名</div>
                    <?php if ($r['signature_img']): ?>
                        <div class="bg-white rounded-lg p-1.5 cursor-pointer hover:ring-2 hover:ring-accent transition-all aspect-[4/3] flex items-center justify-center"
                             @click="showImageModal = true; modalImage = '/assets/images/<?php echo htmlspecialchars($r['signature_img']); ?>'; modalTitle = '學員簽名 - <?php echo htmlspecialchars($r['student_nickname'] ?: $r['student_name']); ?>'">
                            <img src="/assets/images/<?php echo htmlspecialchars($r['signature_img']); ?>" class="max-w-full max-h-full object-contain">
                        </div>
                    <?php else: ?>
                        <div class="bg-slate-700/30 rounded-lg aspect-[4/3] flex flex-col items-center justify-center text-slate-600">
                            <i class="fas fa-signature text-lg"></i>
                            <span class="text-[10px] mt-1">無</span>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- 照片 -->
                <div>
                    <div class="text-[10px] text-slate-500 uppercase font-bold mb-1.5">照片</div>
                    <?php if ($r['class_photo_img']): ?>
                        <div class="rounded-lg overflow-hidden cursor-pointer hover:ring-2 hover:ring-accent transition-all aspect-[4/3]"
                             @click="showImageModal = true; modalImage = '/assets/images/<?php echo htmlspecialchars($r['class_photo_img']); ?>'; modalTitle = '課程照片 - <?php echo date('Y/m/d', strtotime($r['start_time'])); ?>'">
                            <img src="/assets/images/<?php echo htmlspecialchars($r['class_photo_img']); ?>" class="w-full h-full object-cover">
                        </div>
                    <?php else: ?>
                        <div class="bg-slate-700/30 rounded-lg aspect-[4/3] flex flex-col items-center justify-center text-slate-600">
                            <i class="fas fa-camera text-lg"></i>
                            <span class="text-[10px] mt-1">無</span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- 底部：詳細資訊 -->
            <div class="px-4 pb-4">
                <div class="flex items-center gap-4 text-xs text-slate-400">
                    <span><i class="fas fa-user-tie text-accent mr-1"></i><?php echo htmlspecialchars($r['coach_nickname'] ?: $r['coach_name']); ?></span>
                    <span><i class="fas fa-map-marker-alt text-accent mr-1"></i><?php echo htmlspecialchars($r['venue_name']); ?></span>
                </div>
                <?php if ($r['coach_note']): ?>
                <div class="mt-2 p-2 bg-slate-900/50 rounded-lg text-xs text-slate-400 line-clamp-2">
                    <?php echo htmlspecialchars($r['coach_note']); ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Table 視圖 -->
    <div x-show="viewMode === 'table'" class="bg-slate-800/30 rounded-2xl border border-white/5 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-white/5 bg-slate-900/50">
                        <th class="text-left p-4 text-slate-400 font-bold text-xs uppercase">學員</th>
                        <th class="text-left p-4 text-slate-400 font-bold text-xs uppercase">時間</th>
                        <th class="text-left p-4 text-slate-400 font-bold text-xs uppercase">教練</th>
                        <th class="text-left p-4 text-slate-400 font-bold text-xs uppercase">場地</th>
                        <th class="text-center p-4 text-slate-400 font-bold text-xs uppercase">簽名</th>
                        <th class="text-center p-4 text-slate-400 font-bold text-xs uppercase">照片</th>
                        <th class="text-center p-4 text-slate-400 font-bold text-xs uppercase">時數</th>
                        <th class="text-center p-4 text-slate-400 font-bold text-xs uppercase">操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($records as $r): ?>
                    <tr class="border-b border-white/5 hover:bg-white/5 transition-colors">
                        <td class="p-4">
                            <div class="flex items-center gap-3">
                                <?php if ($r['student_avatar']): ?>
                                    <img src="/assets/images/<?php echo htmlspecialchars($r['student_avatar']); ?>" class="w-8 h-8 rounded-lg object-cover">
                                <?php else: ?>
                                    <div class="w-8 h-8 rounded-lg bg-slate-700 flex items-center justify-center text-slate-500 text-xs">
                                        <i class="fas fa-user"></i>
                                    </div>
                                <?php endif; ?>
                                <span class="text-white font-medium"><?php echo htmlspecialchars($r['student_nickname'] ?: $r['student_name']); ?></span>
                            </div>
                        </td>
                        <td class="p-4 text-slate-300"><?php echo date('m/d H:i', strtotime($r['start_time'])); ?></td>
                        <td class="p-4 text-slate-300"><?php echo htmlspecialchars($r['coach_nickname'] ?: $r['coach_name']); ?></td>
                        <td class="p-4 text-slate-300"><?php echo htmlspecialchars($r['venue_name']); ?></td>
                        <td class="p-4 text-center">
                            <?php if ($r['signature_img']): ?>
                                <button @click="showImageModal = true; modalImage = '/assets/images/<?php echo htmlspecialchars($r['signature_img']); ?>'; modalTitle = '學員簽名'" 
                                        class="w-8 h-8 rounded-lg bg-green-500/20 text-green-400 hover:bg-green-500 hover:text-white transition-all">
                                    <i class="fas fa-signature"></i>
                                </button>
                            <?php else: ?>
                                <span class="text-slate-600">-</span>
                            <?php endif; ?>
                        </td>
                        <td class="p-4 text-center">
                            <?php if ($r['class_photo_img']): ?>
                                <button @click="showImageModal = true; modalImage = '/assets/images/<?php echo htmlspecialchars($r['class_photo_img']); ?>'; modalTitle = '課程照片'" 
                                        class="w-8 h-8 rounded-lg bg-purple-500/20 text-purple-400 hover:bg-purple-500 hover:text-white transition-all">
                                    <i class="fas fa-image"></i>
                                </button>
                            <?php else: ?>
                                <span class="text-slate-600">-</span>
                            <?php endif; ?>
                        </td>
                        <td class="p-4 text-center text-blue-400 font-bold"><?php echo $r['duration_hours']; ?>小時</td>
                        <td class="p-4 text-center">
                            <button @click="showDeleteModal = true; deleteId = <?php echo $r['id']; ?>; deleteName = '<?php echo htmlspecialchars($r['student_nickname'] ?: $r['student_name'], ENT_QUOTES); ?>'" 
                                    class="w-8 h-8 rounded-lg bg-red-500/10 text-red-400 hover:bg-red-500 hover:text-white transition-all">
                                <i class="fas fa-trash text-xs"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <?php if (count($records) == 0): ?>
        <div class="py-16 text-center text-slate-500">
            <i class="fas fa-folder-open text-4xl mb-3 opacity-50"></i>
            <p>此月份沒有已完成的課程紀錄</p>
        </div>
        <?php endif; ?>
    </div>

    <?php if (count($records) == 0 && $view_mode == 'grid'): ?>
    <div class="bg-slate-800/30 rounded-2xl border border-white/5 py-16 text-center text-slate-500">
        <i class="fas fa-folder-open text-4xl mb-3 opacity-50"></i>
        <p>此月份沒有已完成的課程紀錄</p>
    </div>
    <?php endif; ?>

    <!-- 圖片放大 Modal -->
    <div x-show="showImageModal" style="display:none" class="fixed inset-0 z-50 flex items-center justify-center p-4" @keydown.escape.window="showImageModal = false">
        <div x-show="showImageModal" x-transition.opacity class="absolute inset-0 bg-black/90 backdrop-blur-sm" @click="showImageModal = false"></div>
        <div x-show="showImageModal" x-transition.scale class="relative max-w-4xl w-full">
            <button @click="showImageModal = false" class="absolute -top-12 right-0 text-white hover:text-accent text-xl">
                <i class="fas fa-times"></i>
            </button>
            <div class="text-white text-center mb-4 font-bold" x-text="modalTitle"></div>
            <img :src="modalImage" class="w-full max-h-[80vh] object-contain rounded-2xl shadow-2xl bg-white">
            <div class="text-center mt-4">
                <a :href="modalImage" download class="inline-flex items-center gap-2 px-6 py-3 bg-accent hover:bg-emerald-600 text-white font-bold rounded-xl transition-all">
                    <i class="fas fa-download"></i>下載圖片
                </a>
            </div>
        </div>
    </div>

    <!-- 刪除確認 Modal -->
    <div x-show="showDeleteModal" style="display:none" class="fixed inset-0 z-50 flex items-center justify-center p-4" @keydown.escape.window="showDeleteModal = false">
        <div x-show="showDeleteModal" x-transition.opacity class="absolute inset-0 bg-black/80 backdrop-blur-sm" @click="showDeleteModal = false"></div>
        <div x-show="showDeleteModal" x-transition.scale class="relative w-full max-w-md bg-slate-900 border border-white/10 rounded-2xl shadow-2xl overflow-hidden">
            <div class="p-6 text-center">
                <div class="w-16 h-16 rounded-full bg-red-500/20 flex items-center justify-center text-red-400 mx-auto mb-4">
                    <i class="fas fa-exclamation-triangle text-3xl"></i>
                </div>
                <h3 class="text-xl font-bold text-white mb-2">確認刪除</h3>
                <p class="text-slate-400 mb-6">確定要刪除 <span class="text-white font-bold" x-text="deleteName"></span> 的課程紀錄嗎？<br>此操作無法復原。</p>
                <div class="flex gap-3">
                    <button @click="showDeleteModal = false" class="flex-1 px-4 py-3 rounded-xl bg-slate-800 text-slate-300 font-bold hover:bg-slate-700 transition-all">
                        取消
                    </button>
                    <form method="POST" class="flex-1">
                        <input type="hidden" name="delete_booking_id" :value="deleteId">
                        <button type="submit" class="w-full px-4 py-3 rounded-xl bg-red-500 text-white font-bold hover:bg-red-600 transition-all">
                            <i class="fas fa-trash mr-2"></i>確認刪除
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once '../includes/admin_footer.php'; ?>
