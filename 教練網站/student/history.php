<?php
require_once '../config.php';
requireRole('student');
require_once '../includes/header.php';

// 取得學員資料
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

// 篩選參數
$filter_status = isset($_GET['status']) ? $_GET['status'] : '';
$filter_year = isset($_GET['year']) ? intval($_GET['year']) : date('Y');

// 分頁參數
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 15;
$offset = ($page - 1) * $per_page;

// 計算總筆數
$count_sql = "
    SELECT COUNT(*) 
    FROM bookings b
    JOIN schedules s ON b.schedule_id = s.id
    WHERE b.student_id = ? 
    AND b.booked_at >= DATE_SUB(NOW(), INTERVAL 1 YEAR)
";
$count_params = [$_SESSION['user_id']];

if ($filter_status) {
    $count_sql .= " AND b.status = ?";
    $count_params[] = $filter_status;
}

$count_stmt = $pdo->prepare($count_sql);
$count_stmt->execute($count_params);
$total_records = $count_stmt->fetchColumn();
$total_pages = ceil($total_records / $per_page);

// 查詢近一年的上課紀錄（分頁）
$sql = "
    SELECT b.*, s.start_time, s.end_time, 
           u.nickname as coach_nickname, u.name as coach_name, u.avatar as coach_avatar,
           v.name as venue_name, v.region,
           cp.specialty
    FROM bookings b
    JOIN schedules s ON b.schedule_id = s.id
    JOIN users u ON s.coach_id = u.id
    LEFT JOIN coach_profiles cp ON u.id = cp.user_id
    JOIN venues v ON s.venue_id = v.id
    WHERE b.student_id = ? 
    AND b.booked_at >= DATE_SUB(NOW(), INTERVAL 1 YEAR)
";
$params = [$_SESSION['user_id']];

if ($filter_status) {
    $sql .= " AND b.status = ?";
    $params[] = $filter_status;
}

$sql .= " ORDER BY s.start_time DESC LIMIT ? OFFSET ?";
$params[] = $per_page;
$params[] = $offset;

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$history = $stmt->fetchAll();

// 統計資料
$stats = $pdo->prepare("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
        SUM(CASE WHEN status IN ('reserved', 'confirmed') THEN 1 ELSE 0 END) as confirmed,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status IN ('cancelled', 'rejected') THEN 1 ELSE 0 END) as cancelled
    FROM bookings 
    WHERE student_id = ? AND booked_at >= DATE_SUB(NOW(), INTERVAL 1 YEAR)
");
$stats->execute([$_SESSION['user_id']]);
$stat = $stats->fetch();

// 已完成課程（時間軸用，依時間正序排列）
$tl_stmt = $pdo->prepare("
    SELECT b.*, s.start_time, s.end_time, s.duration_hours,
           u.nickname as coach_nickname, u.name as coach_name, u.avatar as coach_avatar,
           v.name as venue_name, v.region,
           cp.specialty
    FROM bookings b
    JOIN schedules s ON b.schedule_id = s.id
    JOIN users u ON s.coach_id = u.id
    LEFT JOIN coach_profiles cp ON u.id = cp.user_id
    JOIN venues v ON s.venue_id = v.id
    WHERE b.student_id = ? AND b.status = 'completed'
    ORDER BY s.start_time ASC
");
$tl_stmt->execute([$_SESSION['user_id']]);
$completed_courses = $tl_stmt->fetchAll();

// 按月份分組
$timeline_months = [];
foreach ($completed_courses as $c) {
    $month_key = date('Y-m', strtotime($c['start_time']));
    $timeline_months[$month_key][] = $c;
}

// 檢視模式
$view_mode = $_GET['view'] ?? 'list';

// 狀態對應
$status_labels = $BOOKING_STATUS_LABELS;
$regions = $REGIONS;
?>

<div class="container py-12">
    <!-- Header -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-8 gap-4">
        <div>
            <h1 class="text-3xl font-bold text-white">上課紀錄</h1>
            <p class="text-slate-400 mt-2">查看近一年的課程紀錄與消費明細</p>
        </div>
        <div class="flex items-center gap-4">
            <div class="bg-gradient-to-r from-slate-800 to-slate-900 px-6 py-3 rounded-xl border border-white/10 flex items-center gap-3 shadow-lg">
                <span class="text-slate-400 text-sm">目前點數</span>
                <span class="text-3xl font-bold text-accent"><?php echo $user['credits']; ?></span>
                <span class="text-slate-500 text-xs self-end mb-1">點</span>
            </div>
        </div>
    </div>

    <!-- 統計卡片 -->
    <div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-8">
        <div class="glass-card p-4 text-center">
            <div class="text-3xl font-bold text-white"><?php echo $stat['total'] ?? 0; ?></div>
            <div class="text-slate-400 text-sm">總課程數</div>
        </div>
        <div class="glass-card p-4 text-center">
            <div class="text-3xl font-bold text-amber-400"><?php echo $stat['pending'] ?? 0; ?></div>
            <div class="text-slate-400 text-sm">待確認</div>
        </div>
        <div class="glass-card p-4 text-center">
            <div class="text-3xl font-bold text-emerald-400"><?php echo $stat['confirmed'] ?? 0; ?></div>
            <div class="text-slate-400 text-sm">已確認</div>
        </div>
        <div class="glass-card p-4 text-center">
            <div class="text-3xl font-bold text-indigo-400"><?php echo $stat['completed'] ?? 0; ?></div>
            <div class="text-slate-400 text-sm">已完成</div>
        </div>
        <div class="glass-card p-4 text-center">
            <div class="text-3xl font-bold text-red-400"><?php echo $stat['cancelled'] ?? 0; ?></div>
            <div class="text-slate-400 text-sm">已取消</div>
        </div>
    </div>

    <!-- 檢視模式切換 + 篩選 -->
    <div class="flex flex-wrap items-center gap-3 mb-6">
        <a href="?view=list<?php echo $filter_status ? '&status=' . $filter_status : ''; ?>" 
           class="px-4 py-2 rounded-lg text-sm font-bold transition-colors <?php echo $view_mode === 'list' ? 'bg-accent text-white' : 'bg-slate-800 text-slate-400 hover:text-white'; ?>">
            <i class="fas fa-list mr-1"></i>列表檢視
        </a>
        <a href="?view=timeline" 
           class="px-4 py-2 rounded-lg text-sm font-bold transition-colors <?php echo $view_mode === 'timeline' ? 'bg-accent text-white' : 'bg-slate-800 text-slate-400 hover:text-white'; ?>">
            <i class="fas fa-stream mr-1"></i>時間軸（已完成）
        </a>
    </div>

    <?php if ($view_mode === 'list'): ?>
    <!-- 篩選 -->
    <form method="GET" class="glass-card p-4 mb-8">
        <input type="hidden" name="view" value="list">
        <div class="flex flex-wrap gap-4 items-center">
            <div class="flex-1 min-w-[150px]">
                <select name="status" class="w-full" onchange="this.form.submit()">
                    <option value="">全部狀態</option>
                    <option value="pending" <?php echo $filter_status == 'pending' ? 'selected' : ''; ?>>待確認</option>
                    <option value="confirmed" <?php echo $filter_status == 'confirmed' ? 'selected' : ''; ?>>已確認</option>
                    <option value="completed" <?php echo $filter_status == 'completed' ? 'selected' : ''; ?>>已完成</option>
                    <option value="cancelled" <?php echo $filter_status == 'cancelled' ? 'selected' : ''; ?>>已取消</option>
                </select>
            </div>
            <a href="history.php?view=list" class="btn btn-outline px-4">
                <i class="fas fa-redo"></i> 重置
            </a>
        </div>
    </form>
    <?php endif; ?>

    <?php if ($view_mode === 'timeline'): ?>
    <!-- 時間軸檢視（已完成課程） -->
    <div class="relative">
        <?php if (empty($completed_courses)): ?>
            <div class="text-center py-24 glass-card">
                <div class="w-20 h-20 bg-slate-800 rounded-full flex items-center justify-center mx-auto mb-6">
                    <i class="fas fa-stream text-3xl text-slate-600"></i>
                </div>
                <h3 class="text-2xl font-bold text-white mb-2">尚無已完成課程</h3>
                <p class="text-slate-400 mb-6">完成課程後會在此顯示您的學習歷程</p>
                <a href="booking.php" class="btn btn-primary">
                    <i class="fas fa-search mr-2"></i> 瀏覽課程
                </a>
            </div>
        <?php else: ?>
            <!-- 累計統計 -->
            <div class="glass-card p-5 mb-8 flex flex-wrap items-center gap-6">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-full bg-indigo-500/20 flex items-center justify-center text-indigo-400"><i class="fas fa-check-circle"></i></div>
                    <div>
                        <div class="text-2xl font-bold text-white"><?php echo count($completed_courses); ?></div>
                        <div class="text-xs text-slate-500">已完成課程</div>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-full bg-accent/20 flex items-center justify-center text-accent"><i class="fas fa-clock"></i></div>
                    <div>
                        <?php 
                        $total_hours = 0;
                        foreach ($completed_courses as $cc) {
                            $dur = (strtotime($cc['end_time']) - strtotime($cc['start_time'])) / 3600;
                            $total_hours += $dur;
                        }
                        ?>
                        <div class="text-2xl font-bold text-white"><?php echo number_format($total_hours, 1); ?></div>
                        <div class="text-xs text-slate-500">累計時數</div>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-full bg-amber-500/20 flex items-center justify-center text-amber-400"><i class="fas fa-calendar-alt"></i></div>
                    <div>
                        <div class="text-2xl font-bold text-white"><?php echo count($timeline_months); ?></div>
                        <div class="text-xs text-slate-500">活躍月份</div>
                    </div>
                </div>
            </div>

            <?php $course_index = 0; foreach ($timeline_months as $month_key => $month_courses): 
                $month_ts = strtotime($month_key . '-01');
                $month_label = date('Y', $month_ts) . ' 年 ' . date('n', $month_ts) . ' 月';
            ?>
            <!-- 月份分隔 -->
            <div class="flex items-center gap-4 mb-6 <?php echo $course_index > 0 ? 'mt-10' : ''; ?>">
                <div class="px-4 py-2 rounded-full bg-indigo-500/20 text-indigo-400 text-sm font-bold border border-indigo-500/20">
                    <i class="fas fa-calendar mr-1"></i><?php echo $month_label; ?>
                    <span class="text-indigo-500 ml-1">(<?php echo count($month_courses); ?> 堂)</span>
                </div>
                <div class="flex-1 h-px bg-gradient-to-r from-indigo-500/30 to-transparent"></div>
            </div>

            <!-- 時間軸 -->
            <div class="relative ml-6 border-l-2 border-indigo-500/20 pl-8 space-y-6 mb-4">
                <?php foreach ($month_courses as $idx => $tc): 
                    $weekdays = ['日','一','二','三','四','五','六'];
                    $start_ts = strtotime($tc['start_time']);
                    $end_ts = strtotime($tc['end_time']);
                    $duration_h = ($end_ts - $start_ts) / 3600;
                    $coach_display = $tc['coach_nickname'] ?: $tc['coach_name'];
                ?>
                <div class="relative group">
                    <!-- 時間軸圓點 -->
                    <div class="absolute -left-[calc(2rem+5px)] top-4 w-3 h-3 rounded-full bg-indigo-500 border-2 border-slate-900 group-hover:scale-125 transition-transform"></div>
                    
                    <!-- 課程卡片 -->
                    <div class="glass-card p-5 hover:border-indigo-500/30 transition-all group-hover:translate-x-1">
                        <div class="flex flex-col md:flex-row md:items-center gap-4">
                            <!-- 日期時間 -->
                            <div class="flex items-center gap-3 min-w-[180px]">
                                <div class="text-center bg-indigo-500/10 rounded-xl px-3 py-2 min-w-[56px]">
                                    <div class="text-xl font-bold text-indigo-400"><?php echo date('d', $start_ts); ?></div>
                                    <div class="text-[10px] text-slate-500 uppercase"><?php echo $weekdays[date('w', $start_ts)]; ?></div>
                                </div>
                                <div>
                                    <div class="text-white font-bold text-sm"><?php echo date('H:i', $start_ts); ?> - <?php echo date('H:i', $end_ts); ?></div>
                                    <div class="text-slate-500 text-xs"><?php echo number_format($duration_h, 1); ?> 小時</div>
                                </div>
                            </div>

                            <!-- 教練 -->
                            <div class="flex items-center gap-3 flex-1">
                                <?php if ($tc['coach_avatar']): ?>
                                    <img src="/assets/images/<?php echo htmlspecialchars($tc['coach_avatar']); ?>" class="w-9 h-9 rounded-full object-cover border border-white/10">
                                <?php else: ?>
                                    <div class="w-9 h-9 rounded-full bg-slate-700 flex items-center justify-center text-slate-500"><i class="fas fa-user text-sm"></i></div>
                                <?php endif; ?>
                                <div>
                                    <div class="text-white font-bold text-sm"><?php echo htmlspecialchars($coach_display); ?></div>
                                    <div class="text-accent text-xs"><?php echo htmlspecialchars($tc['specialty'] ?? '教練'); ?></div>
                                </div>
                            </div>

                            <!-- 場地 -->
                            <div class="text-sm text-slate-400">
                                <i class="fas fa-map-pin mr-1 text-slate-600"></i><?php echo htmlspecialchars($tc['venue_name']); ?>
                                <span class="text-slate-600 ml-1"><?php echo $regions[$tc['region']] ?? ''; ?></span>
                            </div>

                            <!-- 完成標記 -->
                            <div class="flex items-center gap-2">
                                <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-indigo-500/20 text-indigo-400 border border-indigo-500/10">
                                    <i class="fas fa-check mr-1"></i>已完成
                                </span>
                                <?php if (!empty($tc['signature_img'])): ?>
                                <span class="text-green-400 text-xs"><i class="fas fa-signature"></i></span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if (!empty($tc['coach_note'])): ?>
                        <div class="mt-3 p-3 bg-slate-800/50 rounded-lg text-sm">
                            <span class="text-slate-500 text-xs"><i class="fas fa-comment mr-1"></i>教練備註：</span>
                            <span class="text-slate-300"><?php echo htmlspecialchars($tc['coach_note']); ?></span>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php $course_index++; endforeach; ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($view_mode === 'list'): ?>
    <!-- 紀錄列表 -->
    <div class="space-y-4">
        <?php if (count($history) > 0): ?>
            <?php foreach ($history as $record): 
                $status_info = $status_labels[$record['status']] ?? $status_labels['reserved'];
            ?>
            <div class="glass-card p-0 overflow-hidden hover:border-accent/30 transition-colors">
                <div class="flex flex-col md:flex-row">
                    <!-- 日期區塊 -->
                    <div class="bg-slate-800/50 p-6 flex flex-col items-center justify-center min-w-[120px] border-b md:border-b-0 md:border-r border-white/5">
                        <div class="text-3xl font-bold text-white"><?php echo date('d', strtotime($record['start_time'])); ?></div>
                        <div class="text-slate-400 text-sm"><?php echo date('Y/m', strtotime($record['start_time'])); ?></div>
                        <div class="text-accent text-xs mt-1"><?php echo date('H:i', strtotime($record['start_time'])); ?></div>
                    </div>
                    
                    <!-- 內容區塊 -->
                    <div class="flex-1 p-6">
                        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                            <div class="flex items-center gap-4">
                                <?php if ($record['coach_avatar']): ?>
                                    <img src="/assets/images/<?php echo htmlspecialchars($record['coach_avatar']); ?>" class="w-12 h-12 rounded-full object-cover border-2 border-slate-700">
                                <?php else: ?>
                                    <div class="w-12 h-12 rounded-full bg-slate-700 flex items-center justify-center text-slate-500">
                                        <i class="fas fa-user"></i>
                                    </div>
                                <?php endif; ?>
                                <div>
                                    <h3 class="text-white font-bold text-lg"><?php echo htmlspecialchars($record['coach_nickname'] ?: $record['coach_name']); ?></h3>
                                    <?php if ($record['coach_nickname'] && $record['coach_name'] && $record['coach_nickname'] !== $record['coach_name']): ?>
                                        <p class="text-slate-500 text-xs"><?php echo htmlspecialchars($record['coach_name']); ?></p>
                                    <?php endif; ?>
                                    <div class="text-slate-400 text-sm">
                                        <span class="text-accent"><?php echo htmlspecialchars($record['specialty'] ?? '教練'); ?></span>
                                        <span class="mx-2">·</span>
                                        <span><?php echo htmlspecialchars($record['venue_name']); ?></span>
                                        <span class="mx-2">·</span>
                                        <span><?php echo $regions[$record['region']] ?? ''; ?></span>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="flex items-center gap-3">
                                <span class="px-3 py-1 rounded-full text-xs font-bold <?php echo $status_info['class']; ?>">
                                    <i class="fas <?php echo $status_info['icon']; ?> mr-1"></i>
                                    <?php echo $status_info['label']; ?>
                                </span>
                                
                                <?php if ($record['status'] == 'completed' && $record['signature_img']): ?>
                                    <span class="text-green-400 text-xs">
                                        <i class="fas fa-signature"></i> 已簽名
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <?php if (in_array($record['status'], ['cancelled', 'rejected'])): ?>
                        <div class="mt-4 p-3 bg-red-500/10 border border-red-500/10 rounded-lg">
                            <div class="flex items-center gap-2 text-xs text-red-400 mb-1">
                                <i class="fas fa-ban"></i>
                                <span>
                                    <?php if ($record['cancelled_by'] === 'coach'): ?>由教練取消<?php elseif ($record['cancelled_by'] === 'student'): ?>由您取消<?php else: ?>已取消<?php endif; ?>
                                    <?php if ($record['cancelled_at']): ?> · <?php echo date('Y/m/d H:i', strtotime($record['cancelled_at'])); ?><?php endif; ?>
                                </span>
                            </div>
                            <?php if ($record['cancel_reason']): ?>
                            <div class="text-slate-300 text-sm"><?php echo htmlspecialchars($record['cancel_reason']); ?></div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>

                        <?php if ($record['coach_note']): ?>
                        <div class="mt-4 p-3 bg-slate-800/50 rounded-lg">
                            <div class="text-xs text-slate-500 mb-1">教練備註</div>
                            <div class="text-slate-300 text-sm"><?php echo htmlspecialchars($record['coach_note']); ?></div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="text-center py-24 glass-card">
                <div class="w-20 h-20 bg-slate-800 rounded-full flex items-center justify-center mx-auto mb-6">
                    <i class="fas fa-calendar-alt text-3xl text-slate-600"></i>
                </div>
                <h3 class="text-2xl font-bold text-white mb-2">尚無上課紀錄</h3>
                <p class="text-slate-400 mb-6">開始預約您的第一堂課程吧！</p>
                <a href="booking.php" class="btn btn-primary">
                    <i class="fas fa-search mr-2"></i> 瀏覽課程
                </a>
            </div>
        <?php endif; ?>
        
        <!-- 分頁導航 -->
        <?php if ($total_pages > 1): ?>
        <div class="mt-8 flex justify-center">
            <div class="flex items-center gap-2">
                <?php if ($page > 1): ?>
                <a href="?view=list&status=<?php echo urlencode($filter_status); ?>&page=<?php echo $page - 1; ?>" 
                   class="px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-white transition-all">
                    <i class="fas fa-chevron-left"></i>
                </a>
                <?php endif; ?>
                
                <?php
                $start_page = max(1, $page - 2);
                $end_page = min($total_pages, $page + 2);
                
                if ($start_page > 1): ?>
                    <a href="?view=list&status=<?php echo urlencode($filter_status); ?>&page=1" 
                       class="px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-white transition-all">1</a>
                    <?php if ($start_page > 2): ?>
                        <span class="px-2 text-slate-500">...</span>
                    <?php endif; ?>
                <?php endif; ?>
                
                <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                <a href="?view=list&status=<?php echo urlencode($filter_status); ?>&page=<?php echo $i; ?>" 
                   class="px-4 py-2 rounded-lg transition-all <?php echo $i == $page ? 'bg-accent text-white' : 'bg-slate-800 hover:bg-slate-700 text-white'; ?>">
                    <?php echo $i; ?>
                </a>
                <?php endfor; ?>
                
                <?php if ($end_page < $total_pages): ?>
                    <?php if ($end_page < $total_pages - 1): ?>
                        <span class="px-2 text-slate-500">...</span>
                    <?php endif; ?>
                    <a href="?view=list&status=<?php echo urlencode($filter_status); ?>&page=<?php echo $total_pages; ?>" 
                       class="px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-white transition-all"><?php echo $total_pages; ?></a>
                <?php endif; ?>
                
                <?php if ($page < $total_pages): ?>
                <a href="?view=list&status=<?php echo urlencode($filter_status); ?>&page=<?php echo $page + 1; ?>" 
                   class="px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-white transition-all">
                    <i class="fas fa-chevron-right"></i>
                </a>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="text-center mt-4 text-sm text-slate-500">
            顯示第 <?php echo $offset + 1; ?> - <?php echo min($offset + $per_page, $total_records); ?> 筆，共 <?php echo $total_records; ?> 筆記錄
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<?php require_once '../includes/footer.php'; ?>
