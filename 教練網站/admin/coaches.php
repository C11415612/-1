<?php
require_once '../config.php';
requireRole('admin');

// 處理停用/啟用教練
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $user_id = intval($_POST['user_id']);
    
    if ($_POST['action'] === 'toggle_active') {
        $new_status = intval($_POST['new_status']);
        $pdo->prepare("UPDATE users SET is_active = ? WHERE id = ? AND role = 'coach'")
            ->execute([$new_status, $user_id]);
        $_SESSION['success'] = $new_status ? '教練已啟用' : '教練已停用';
        header('Location: coaches.php');
        exit;
    }
    
    // 更新教練等級（可手動輸入）
    if ($_POST['action'] === 'update_level') {
        $coach_level = trim($_POST['coach_level']);
        $pdo->prepare("UPDATE coach_profiles SET coach_level = ? WHERE user_id = ?")
            ->execute([$coach_level, $user_id]);
        $_SESSION['success'] = '教練等級已更新';
        header('Location: coaches.php');
        exit;
    }
}

// 篩選參數
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';

// 分頁參數
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 20;
$offset = ($page - 1) * $per_page;

// 計算總筆數
$count_sql = "SELECT COUNT(*) FROM users WHERE role = 'coach'";
$count_params = [];

if ($search) {
    $count_sql .= " AND (name LIKE ? OR nickname LIKE ? OR email LIKE ? OR phone LIKE ?)";
    $search_term = "%$search%";
    $count_params = [$search_term, $search_term, $search_term, $search_term];
}

if ($status_filter === 'active') {
    $count_sql .= " AND is_active = 1";
} elseif ($status_filter === 'inactive') {
    $count_sql .= " AND is_active = 0";
}

$count_stmt = $pdo->prepare($count_sql);
$count_stmt->execute($count_params);
$total_records = $count_stmt->fetchColumn();
$total_pages = ceil($total_records / $per_page);

// 查詢教練列表
$sql = "
    SELECT u.*, 
           cp.coach_level, cp.base_hourly_rate, cp.specialty, cp.years_experience,
           (SELECT COUNT(*) FROM schedules s 
            WHERE s.coach_id = u.id 
            AND s.status IN ('open', 'booked')
            AND s.start_time > NOW()) as upcoming_slots,
           (SELECT COUNT(*) FROM bookings b 
            JOIN schedules s ON b.schedule_id = s.id 
            WHERE s.coach_id = u.id 
            AND b.status IN ('pending', 'confirmed', 'reserved')
            AND s.start_time > NOW()) as pending_classes
    FROM users u
    LEFT JOIN coach_profiles cp ON u.id = cp.user_id
    WHERE u.role = 'coach'
";
$params = [];

if ($search) {
    $sql .= " AND (u.name LIKE ? OR u.nickname LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)";
    $params = [$search_term, $search_term, $search_term, $search_term];
}

if ($status_filter === 'active') {
    $sql .= " AND u.is_active = 1";
} elseif ($status_filter === 'inactive') {
    $sql .= " AND u.is_active = 0";
}

$sql .= " ORDER BY u.created_at DESC LIMIT ? OFFSET ?";
$params[] = $per_page;
$params[] = $offset;

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$coaches = $stmt->fetchAll();

$page_title = '教練管理';
require_once '../includes/admin_header.php';
?>

<div class="min-h-screen bg-gradient-to-br from-slate-900 via-slate-800 to-slate-900 p-6">
    <div class="max-w-7xl mx-auto">
        <!-- 頁面標題 -->
        <div class="mb-8">
            <h1 class="text-3xl font-black text-white mb-2">
                <i class="fas fa-chalkboard-teacher mr-3 text-green-400"></i>教練管理
            </h1>
            <p class="text-slate-400">管理所有教練帳號，設定等級和時薪</p>
        </div>

        <?php if (isset($_SESSION['success'])): ?>
        <div class="mb-6 p-4 bg-green-500/10 border border-green-500/20 rounded-xl text-green-400">
            <i class="fas fa-check-circle mr-2"></i><?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
        </div>
        <?php endif; ?>

        <!-- 篩選和搜尋 -->
        <div class="glass-card p-6 mb-6">
            <form method="GET" class="flex flex-col md:flex-row gap-4">
                <div class="flex-1">
                    <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" 
                           placeholder="搜尋姓名、暱稱、Email、電話..." 
                           class="w-full bg-slate-900/80 border border-white/10 rounded-lg px-4 py-2 text-white">
                </div>
                <select name="status" class="bg-slate-900/80 border border-white/10 rounded-lg px-4 py-2 text-white">
                    <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>全部狀態</option>
                    <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>啟用中</option>
                    <option value="inactive" <?php echo $status_filter === 'inactive' ? 'selected' : ''; ?>>已停用</option>
                </select>
                <button type="submit" class="btn btn-primary px-6">
                    <i class="fas fa-search mr-2"></i>搜尋
                </button>
            </form>
        </div>

        <!-- 教練列表 -->
        <div class="glass-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-slate-800/50 border-b border-white/10">
                        <tr>
                            <th class="px-6 py-4 text-left text-xs font-bold text-slate-400 uppercase">教練資訊</th>
                            <th class="px-6 py-4 text-left text-xs font-bold text-slate-400 uppercase">聯絡方式</th>
                            <th class="px-6 py-4 text-center text-xs font-bold text-slate-400 uppercase">等級</th>
                            <th class="px-6 py-4 text-center text-xs font-bold text-slate-400 uppercase">時薪</th>
                            <th class="px-6 py-4 text-center text-xs font-bold text-slate-400 uppercase">待確認課程</th>
                            <th class="px-6 py-4 text-center text-xs font-bold text-slate-400 uppercase">狀態</th>
                            <th class="px-6 py-4 text-center text-xs font-bold text-slate-400 uppercase">操作</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        <?php foreach ($coaches as $coach): ?>
                        <tr class="hover:bg-white/5 transition-colors">
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-3">
                                    <?php if ($coach['avatar']): ?>
                                    <img src="/assets/images/<?php echo basename($coach['avatar']); ?>" 
                                         class="w-10 h-10 rounded-full object-cover">
                                    <?php else: ?>
                                    <div class="w-10 h-10 rounded-full bg-slate-700 flex items-center justify-center">
                                        <i class="fas fa-user text-slate-500"></i>
                                    </div>
                                    <?php endif; ?>
                                    <div>
                                        <div class="font-bold text-white">
                                            <?php echo htmlspecialchars($coach['nickname'] ?: $coach['name']); ?>
                                        </div>
                                        <div class="text-xs text-slate-500">ID: <?php echo $coach['id']; ?></div>
                                        <?php if ($coach['specialty']): ?>
                                        <div class="text-xs text-blue-400 mt-1">
                                            <?php echo htmlspecialchars($coach['specialty']); ?>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-4">
                                <div class="text-sm text-slate-300">
                                    <?php if ($coach['email']): ?>
                                    <div class="mb-1">
                                        <i class="fas fa-envelope text-slate-500 mr-2"></i>
                                        <?php echo htmlspecialchars($coach['email']); ?>
                                    </div>
                                    <?php endif; ?>
                                    <?php if ($coach['phone']): ?>
                                    <div>
                                        <i class="fas fa-phone text-slate-500 mr-2"></i>
                                        <?php echo htmlspecialchars($coach['phone']); ?>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="px-6 py-4 text-center">
                                <div x-data="{ editing: false, level: '<?php echo htmlspecialchars($coach['coach_level'] ?? ''); ?>' }">
                                    <div x-show="!editing" class="flex items-center justify-center gap-2">
                                        <span class="px-3 py-1 rounded-full bg-purple-500/20 text-purple-400 text-xs font-bold">
                                            <?php echo htmlspecialchars($coach['coach_level'] ?: '未設定'); ?>
                                        </span>
                                        <button @click="editing = true" class="text-slate-400 hover:text-white">
                                            <i class="fas fa-edit text-xs"></i>
                                        </button>
                                    </div>
                                    <form x-show="editing" method="POST" class="flex items-center gap-2">
                                        <input type="hidden" name="action" value="update_level">
                                        <input type="hidden" name="user_id" value="<?php echo $coach['id']; ?>">
                                        <input type="text" name="coach_level" x-model="level" 
                                               class="bg-slate-900 border border-white/10 rounded px-2 py-1 text-white text-sm w-32"
                                               placeholder="輸入等級">
                                        <button type="submit" class="text-green-400 hover:text-green-300">
                                            <i class="fas fa-check"></i>
                                        </button>
                                        <button type="button" @click="editing = false" class="text-red-400 hover:text-red-300">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                            <td class="px-6 py-4 text-center">
                                <span class="text-green-400 font-bold">
                                    $<?php echo number_format($coach['base_hourly_rate'] ?? 0); ?>
                                </span>
                            </td>
                            <td class="px-6 py-4 text-center">
                                <?php if ($coach['pending_classes'] > 0): ?>
                                <span class="px-3 py-1 rounded-full bg-amber-500/20 text-amber-400 text-sm font-bold">
                                    <?php echo $coach['pending_classes']; ?> 堂
                                </span>
                                <?php else: ?>
                                <span class="text-slate-500 text-sm">無</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4 text-center">
                                <?php if ($coach['is_active']): ?>
                                <span class="px-3 py-1 rounded-full bg-green-500/20 text-green-400 text-xs font-bold">
                                    啟用中
                                </span>
                                <?php else: ?>
                                <span class="px-3 py-1 rounded-full bg-red-500/20 text-red-400 text-xs font-bold">
                                    已停用
                                </span>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4">
                                <div class="flex items-center justify-center gap-2">
                                    <a href="../coach/history.php?coach_id=<?php echo $coach['id']; ?>" 
                                       class="px-3 py-1 rounded-lg bg-blue-500/20 hover:bg-blue-500/30 text-blue-400 text-sm transition-all"
                                       title="查看課程記錄">
                                        <i class="fas fa-history"></i>
                                    </a>
                                    <form method="POST" class="inline" onsubmit="return confirm('確定要<?php echo $coach['is_active'] ? '停用' : '啟用'; ?>此教練嗎？');">
                                        <input type="hidden" name="action" value="toggle_active">
                                        <input type="hidden" name="user_id" value="<?php echo $coach['id']; ?>">
                                        <input type="hidden" name="new_status" value="<?php echo $coach['is_active'] ? 0 : 1; ?>">
                                        <button type="submit" 
                                                class="px-3 py-1 rounded-lg <?php echo $coach['is_active'] ? 'bg-red-500/20 hover:bg-red-500/30 text-red-400' : 'bg-green-500/20 hover:bg-green-500/30 text-green-400'; ?> text-sm transition-all"
                                                title="<?php echo $coach['is_active'] ? '停用' : '啟用'; ?>">
                                            <i class="fas fa-<?php echo $coach['is_active'] ? 'ban' : 'check'; ?>"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        
                        <?php if (empty($coaches)): ?>
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center text-slate-500">
                                <i class="fas fa-user-slash text-4xl mb-4"></i>
                                <div>找不到符合條件的教練</div>
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 分頁導航 -->
        <?php if ($total_pages > 1): ?>
        <div class="mt-6 flex justify-center">
            <div class="flex items-center gap-2">
                <?php if ($page > 1): ?>
                <a href="?search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status_filter); ?>&page=<?php echo $page - 1; ?>" 
                   class="px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-white transition-all">
                    <i class="fas fa-chevron-left"></i>
                </a>
                <?php endif; ?>
                
                <?php
                $start_page = max(1, $page - 2);
                $end_page = min($total_pages, $page + 2);
                
                for ($i = $start_page; $i <= $end_page; $i++): ?>
                <a href="?search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status_filter); ?>&page=<?php echo $i; ?>" 
                   class="px-4 py-2 rounded-lg transition-all <?php echo $i == $page ? 'bg-accent text-white' : 'bg-slate-800 hover:bg-slate-700 text-white'; ?>">
                    <?php echo $i; ?>
                </a>
                <?php endfor; ?>
                
                <?php if ($page < $total_pages): ?>
                <a href="?search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status_filter); ?>&page=<?php echo $page + 1; ?>" 
                   class="px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-white transition-all">
                    <i class="fas fa-chevron-right"></i>
                </a>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="text-center mt-4 text-sm text-slate-500">
            顯示第 <?php echo $offset + 1; ?> - <?php echo min($offset + $per_page, $total_records); ?> 筆，共 <?php echo $total_records; ?> 位教練
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
