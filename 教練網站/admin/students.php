<?php
require_once '../config.php';
requireRole('admin');

// 處理停用/啟用學員
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $user_id = intval($_POST['user_id']);
    
    if ($_POST['action'] === 'toggle_active') {
        $new_status = intval($_POST['new_status']);
        $pdo->prepare("UPDATE users SET is_active = ? WHERE id = ? AND role = 'student'")
            ->execute([$new_status, $user_id]);
        $_SESSION['success'] = $new_status ? '學員已啟用' : '學員已停用';
        header('Location: students.php');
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
$count_sql = "SELECT COUNT(*) FROM users WHERE role = 'student'";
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

// 查詢學員列表
$sql = "
    SELECT u.*, 
           u.tennis_level_custom,
           u.credits as current_credits,
           (SELECT COUNT(*) FROM bookings b 
            JOIN schedules s ON b.schedule_id = s.id 
            WHERE b.student_id = u.id 
            AND b.status IN ('pending', 'confirmed', 'reserved')
            AND s.start_time > NOW()) as pending_classes,
           (SELECT SUM(p.credit_amount) FROM orders o 
            JOIN packages p ON o.package_id = p.id
            WHERE o.user_id = u.id AND o.payment_status = 'verified') as total_credits
    FROM users u
    WHERE u.role = 'student'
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
$students = $stmt->fetchAll();

$page_title = '學員管理';
require_once '../includes/admin_header.php';
?>

<div class="min-h-screen bg-gradient-to-br from-slate-900 via-slate-800 to-slate-900 p-6">
    <div class="max-w-7xl mx-auto">
        <!-- 頁面標題 -->
        <div class="mb-8">
            <h1 class="text-3xl font-black text-white mb-2">
                <i class="fas fa-user-graduate mr-3 text-blue-400"></i>學員管理
            </h1>
            <p class="text-slate-400">管理所有學員帳號，查看課程狀態和點數餘額</p>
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
                <a href="export.php?type=all_student_transactions&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status_filter); ?>" 
                   class="px-6 py-2 bg-emerald-500 hover:bg-emerald-600 text-white font-bold rounded-lg transition-all flex items-center justify-center whitespace-nowrap">
                    <i class="fas fa-file-excel mr-2"></i>匯出交易紀錄
                </a>
            </form>
        </div>

        <!-- 學員列表 -->
        <div class="glass-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-slate-800/50 border-b border-white/10">
                        <tr>
                            <th class="px-6 py-4 text-left text-xs font-bold text-slate-400 uppercase">學員資訊</th>
                            <th class="px-6 py-4 text-left text-xs font-bold text-slate-400 uppercase">聯絡方式</th>
                            <th class="px-6 py-4 text-center text-xs font-bold text-slate-400 uppercase">未完成課程</th>
                            <th class="px-6 py-4 text-center text-xs font-bold text-slate-400 uppercase">點數餘額</th>
                            <th class="px-6 py-4 text-center text-xs font-bold text-slate-400 uppercase">狀態</th>
                            <th class="px-6 py-4 text-center text-xs font-bold text-slate-400 uppercase">操作</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        <?php foreach ($students as $student): ?>
                        <tr class="hover:bg-white/5 transition-colors">
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-3">
                                    <?php if ($student['avatar']): ?>
                                    <img src="/assets/images/<?php echo basename($student['avatar']); ?>" 
                                         class="w-10 h-10 rounded-full object-cover">
                                    <?php else: ?>
                                    <div class="w-10 h-10 rounded-full bg-slate-700 flex items-center justify-center">
                                        <i class="fas fa-user text-slate-500"></i>
                                    </div>
                                    <?php endif; ?>
                                    <div>
                                        <div class="font-bold text-white">
                                            <?php echo htmlspecialchars($student['nickname'] ?: $student['name']); ?>
                                        </div>
                                        <div class="text-xs text-slate-500">ID: <?php echo $student['id']; ?></div>
                                        <?php if ($student['tennis_level_custom']): ?>
                                        <span class="text-xs px-2 py-0.5 rounded bg-blue-500/20 text-blue-400">
                                            <?php echo htmlspecialchars($student['tennis_level_custom']); ?>
                                        </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-4">
                                <div class="text-sm text-slate-300">
                                    <?php if ($student['email']): ?>
                                    <div class="mb-1">
                                        <i class="fas fa-envelope text-slate-500 mr-2"></i>
                                        <?php echo htmlspecialchars($student['email']); ?>
                                    </div>
                                    <?php endif; ?>
                                    <?php if ($student['phone']): ?>
                                    <div>
                                        <i class="fas fa-phone text-slate-500 mr-2"></i>
                                        <?php echo htmlspecialchars($student['phone']); ?>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="px-6 py-4 text-center">
                                <?php if ($student['pending_classes'] > 0): ?>
                                <span class="px-3 py-1 rounded-full bg-amber-500/20 text-amber-400 text-sm font-bold">
                                    <?php echo $student['pending_classes']; ?> 堂
                                </span>
                                <?php else: ?>
                                <span class="text-slate-500 text-sm">無</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4 text-center">
                                <span class="text-green-400 font-bold">
                                    <?php echo number_format($student['current_credits'] ?? 0); ?> 點
                                </span>
                            </td>
                            <td class="px-6 py-4 text-center">
                                <?php if ($student['is_active']): ?>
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
                                    <a href="../student/history.php?student_id=<?php echo $student['id']; ?>" 
                                       class="px-3 py-1 rounded-lg bg-blue-500/20 hover:bg-blue-500/30 text-blue-400 text-sm transition-all"
                                       title="查看課程記錄">
                                        <i class="fas fa-history"></i>
                                    </a>
                                    <form method="POST" class="inline" onsubmit="return confirm('確定要<?php echo $student['is_active'] ? '停用' : '啟用'; ?>此學員嗎？');">
                                        <input type="hidden" name="action" value="toggle_active">
                                        <input type="hidden" name="user_id" value="<?php echo $student['id']; ?>">
                                        <input type="hidden" name="new_status" value="<?php echo $student['is_active'] ? 0 : 1; ?>">
                                        <button type="submit" 
                                                class="px-3 py-1 rounded-lg <?php echo $student['is_active'] ? 'bg-red-500/20 hover:bg-red-500/30 text-red-400' : 'bg-green-500/20 hover:bg-green-500/30 text-green-400'; ?> text-sm transition-all"
                                                title="<?php echo $student['is_active'] ? '停用' : '啟用'; ?>">
                                            <i class="fas fa-<?php echo $student['is_active'] ? 'ban' : 'check'; ?>"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        
                        <?php if (empty($students)): ?>
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center text-slate-500">
                                <i class="fas fa-user-slash text-4xl mb-4"></i>
                                <div>找不到符合條件的學員</div>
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
            顯示第 <?php echo $offset + 1; ?> - <?php echo min($offset + $per_page, $total_records); ?> 筆，共 <?php echo $total_records; ?> 位學員
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
