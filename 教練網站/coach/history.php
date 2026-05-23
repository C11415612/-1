<?php
require_once '../config.php';
requireRole('coach');
require_once '../includes/header.php';

$coach_id = $_SESSION['user_id'];

// 篩選參數
$filter_status = isset($_GET['status']) ? $_GET['status'] : '';

// 分頁參數
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 15;
$offset = ($page - 1) * $per_page;

// 計算總筆數
$count_sql = "
    SELECT COUNT(*) 
    FROM bookings b
    JOIN schedules s ON b.schedule_id = s.id
    WHERE s.coach_id = ? 
    AND b.booked_at >= DATE_SUB(NOW(), INTERVAL 1 YEAR)
";
$count_params = [$coach_id];

if ($filter_status) {
    $count_sql .= " AND b.status = ?";
    $count_params[] = $filter_status;
}

$count_stmt = $pdo->prepare($count_sql);
$count_stmt->execute($count_params);
$total_records = $count_stmt->fetchColumn();
$total_pages = ceil($total_records / $per_page);

// 查詢課程紀錄（分頁）
$sql = "
    SELECT b.*, s.start_time, s.end_time, s.duration_hours,
           u.name as student_name, u.nickname as student_nickname, u.avatar as student_avatar, 
           u.phone as student_phone, u.email as student_email,
           u.tennis_level_custom, u.health_status, u.learning_goals,
           v.name as venue_name, v.region, v.address
    FROM bookings b
    JOIN schedules s ON b.schedule_id = s.id
    JOIN users u ON b.student_id = u.id
    JOIN venues v ON s.venue_id = v.id
    WHERE s.coach_id = ? 
    AND b.booked_at >= DATE_SUB(NOW(), INTERVAL 1 YEAR)
";
$params = [$coach_id];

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

// 統計資料（包含營業額）
$stats = $pdo->prepare("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN b.status = 'completed' THEN 1 ELSE 0 END) as completed,
        SUM(CASE WHEN b.status IN ('reserved', 'confirmed') THEN 1 ELSE 0 END) as confirmed,
        SUM(CASE WHEN b.status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN b.status IN ('cancelled', 'rejected') THEN 1 ELSE 0 END) as cancelled,
        COALESCE(SUM(CASE WHEN b.status = 'completed' THEN t.coach_fee ELSE 0 END), 0) as total_revenue,
        COALESCE(SUM(CASE WHEN b.status = 'completed' THEN t.total_revenue ELSE 0 END), 0) as total_class_revenue
    FROM bookings b
    JOIN schedules s ON b.schedule_id = s.id
    LEFT JOIN transactions t ON b.id = t.booking_id
    WHERE s.coach_id = ? AND b.booked_at >= DATE_SUB(NOW(), INTERVAL 1 YEAR)
");
$stats->execute([$coach_id]);
$stat = $stats->fetch();

// 狀態對應
$status_labels = $BOOKING_STATUS_LABELS;
$regions = $REGIONS;
?>

<div class="container py-12" x-data="{ showStudentModal: false, currentStudent: null }">
    <!-- Header -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-8 gap-4">
        <div>
            <h1 class="text-3xl font-bold text-white flex items-center gap-3">
                <i class="fas fa-history text-accent"></i>
                課程紀錄
            </h1>
            <p class="text-slate-400 mt-2">查看近一年的授課紀錄</p>
        </div>
        <div class="flex items-center gap-4">
            <a href="calendar.php" class="btn btn-outline px-4 py-2">
                <i class="fas fa-calendar-alt mr-2"></i>課程日曆
            </a>
            <a href="schedule.php" class="btn btn-primary px-4 py-2">
                <i class="fas fa-clock mr-2"></i>管理時段
            </a>
        </div>
    </div>

    <!-- 營業額統計 -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
        <div class="glass-card p-6 border-l-4 border-l-accent">
            <div class="flex items-center justify-between">
                <div>
                    <div class="text-slate-400 text-sm mb-1">
                        <i class="fas fa-dollar-sign mr-1"></i>總營業額（教練費）
                    </div>
                    <div class="text-3xl font-bold text-accent">NT$ <?php echo number_format($stat['total_revenue'] ?? 0); ?></div>
                    <div class="text-slate-500 text-xs mt-1">近一年已完成課程</div>
                </div>
                <div class="w-16 h-16 rounded-full bg-accent/20 flex items-center justify-center">
                    <i class="fas fa-coins text-accent text-2xl"></i>
                </div>
            </div>
        </div>
        <div class="glass-card p-6 border-l-4 border-l-blue-500">
            <div class="flex items-center justify-between">
                <div>
                    <div class="text-slate-400 text-sm mb-1">
                        <i class="fas fa-chart-line mr-1"></i>課程總收入
                    </div>
                    <div class="text-3xl font-bold text-blue-400">NT$ <?php echo number_format($stat['total_class_revenue'] ?? 0); ?></div>
                    <div class="text-slate-500 text-xs mt-1">包含場地費、燈光費</div>
                </div>
                <div class="w-16 h-16 rounded-full bg-blue-500/20 flex items-center justify-center">
                    <i class="fas fa-money-bill-wave text-blue-400 text-2xl"></i>
                </div>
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

    <!-- 篩選 -->
    <form method="GET" class="glass-card p-4 mb-8">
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
            <a href="history.php" class="btn btn-outline px-4">
                <i class="fas fa-redo"></i> 重置
            </a>
        </div>
    </form>

    <!-- 紀錄列表 -->
    <div class="space-y-4">
        <?php if (count($history) > 0): ?>
            <?php foreach ($history as $record): 
                $status_info = $status_labels[$record['status']] ?? $status_labels['pending'];
                $student_display = $record['student_nickname'] ?: $record['student_name'];
                $student_real = ($record['student_nickname'] && $record['student_name'] && $record['student_nickname'] !== $record['student_name']) ? $record['student_name'] : '';
            ?>
            <div class="glass-card p-0 overflow-hidden hover:border-accent/30 transition-colors">
                <div class="flex flex-col md:flex-row">
                    <!-- 日期區塊 -->
                    <div class="bg-slate-800/50 p-6 flex flex-col items-center justify-center min-w-[120px] border-b md:border-b-0 md:border-r border-white/5">
                        <div class="text-3xl font-bold text-white"><?php echo date('d', strtotime($record['start_time'])); ?></div>
                        <div class="text-slate-400 text-sm"><?php echo date('Y/m', strtotime($record['start_time'])); ?></div>
                        <div class="text-accent text-xs mt-1"><?php echo date('H:i', strtotime($record['start_time'])); ?></div>
                    </div>
                    
                    <!-- 主要內容 -->
                    <div class="flex-1 p-6">
                        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                            <div>
                                <div class="flex items-center gap-3 mb-2">
                                    <span class="text-white font-bold text-lg cursor-pointer hover:text-accent transition-colors"
                                          @click="showStudentModal = true; currentStudent = {
                                              name: '<?php echo htmlspecialchars($student_display, ENT_QUOTES); ?>',
                                              realName: '<?php echo htmlspecialchars($student_real, ENT_QUOTES); ?>',
                                              avatar: '<?php echo htmlspecialchars($record['student_avatar'] ?? '', ENT_QUOTES); ?>',
                                              phone: '<?php echo htmlspecialchars($record['student_phone'] ?? '', ENT_QUOTES); ?>',
                                              email: '<?php echo htmlspecialchars($record['student_email'] ?? '', ENT_QUOTES); ?>',
                                              level: '<?php echo htmlspecialchars($record['tennis_level_custom'] ?? '未設定', ENT_QUOTES); ?>',
                                              health: '<?php echo htmlspecialchars($record['health_status'] ?? '', ENT_QUOTES); ?>',
                                              goals: '<?php echo htmlspecialchars($record['learning_goals'] ?? '', ENT_QUOTES); ?>'
                                          }"><i class="fas fa-user-circle text-slate-600 mr-1 text-sm"></i><?php echo htmlspecialchars($student_display); ?></span>
                                    <?php if ($student_real): ?><span class="text-slate-500 text-sm">(<?php echo htmlspecialchars($student_real); ?>)</span><?php endif; ?>
                                    <span class="px-3 py-1 rounded-full text-xs font-bold <?php echo $status_info['class']; ?>">
                                        <i class="fas <?php echo $status_info['icon']; ?> mr-1"></i>
                                        <?php echo $status_info['label']; ?>
                                    </span>
                                </div>
                                <div class="flex flex-wrap gap-4 text-sm text-slate-400">
                                    <span>
                                        <i class="fas fa-map-marker-alt text-accent mr-1"></i>
                                        <?php echo htmlspecialchars($record['venue_name']); ?>
                                        <span class="text-slate-500">(<?php echo $regions[$record['region']] ?? ''; ?>)</span>
                                    </span>
                                    <span>
                                        <i class="fas fa-clock text-accent mr-1"></i>
                                        <?php echo date('H:i', strtotime($record['start_time'])); ?> - <?php echo date('H:i', strtotime($record['end_time'])); ?>
                                    </span>
                                </div>
                                <?php if ($record['student_phone']): ?>
                                <div class="mt-2">
                                    <a href="tel:<?php echo htmlspecialchars($record['student_phone']); ?>" class="text-accent text-sm hover:underline">
                                        <i class="fas fa-phone mr-1"></i><?php echo htmlspecialchars($record['student_phone']); ?>
                                    </a>
                                </div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="flex items-center gap-2">
                                <?php if ($record['status'] == 'pending'): ?>
                                <a href="schedule.php" class="btn btn-primary px-4 py-2 text-sm">
                                    <i class="fas fa-check mr-1"></i>前往確認
                                </a>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if (in_array($record['status'], ['cancelled', 'rejected'])): ?>
                        <div class="mt-4 p-3 bg-red-500/10 border border-red-500/10 rounded-lg">
                            <div class="flex items-center gap-2 text-xs text-red-400 mb-1">
                                <i class="fas fa-ban"></i>
                                <span>
                                    <?php if ($record['cancelled_by'] === 'student'): ?>由學員取消<?php elseif ($record['cancelled_by'] === 'coach'): ?>由您取消<?php else: ?>已取消<?php endif; ?>
                                    <?php if ($record['cancelled_at']): ?> · <?php echo date('Y/m/d H:i', strtotime($record['cancelled_at'])); ?><?php endif; ?>
                                </span>
                            </div>
                            <?php if ($record['cancel_reason']): ?>
                            <div class="text-slate-300 text-sm"><?php echo htmlspecialchars($record['cancel_reason']); ?></div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="glass-card p-12 text-center">
                <i class="fas fa-calendar-times text-4xl text-slate-600 mb-4"></i>
                <p class="text-slate-400">目前沒有課程紀錄</p>
                <a href="schedule.php" class="inline-block mt-4 text-accent hover:text-accent/80">
                    <i class="fas fa-plus mr-1"></i>開放時段讓學員預約
                </a>
            </div>
        <?php endif; ?>
    </div>

    <!-- 學員資訊彈窗 -->
    <div x-show="showStudentModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" @keydown.escape.window="showStudentModal = false">
        <div x-show="showStudentModal" x-transition.opacity class="absolute inset-0 bg-black/80 backdrop-blur-sm" @click="showStudentModal = false"></div>
        <div x-show="showStudentModal" x-transition.scale class="relative w-full max-w-md bg-slate-900 border border-white/10 rounded-2xl shadow-2xl overflow-hidden">
            <div class="p-6 border-b border-white/10 bg-slate-800 flex justify-between items-center">
                <h3 class="text-xl font-bold text-white">學員資訊</h3>
                <button @click="showStudentModal = false" class="text-slate-400 hover:text-white"><i class="fas fa-times text-xl"></i></button>
            </div>
            <div class="p-6">
                <div class="flex items-center gap-4 mb-6">
                    <template x-if="currentStudent && currentStudent.avatar">
                        <img :src="'/assets/images/' + currentStudent.avatar" class="w-16 h-16 rounded-full object-cover border-2 border-accent">
                    </template>
                    <template x-if="currentStudent && !currentStudent.avatar">
                        <div class="w-16 h-16 rounded-full bg-slate-700 flex items-center justify-center text-slate-500 border-2 border-accent">
                            <i class="fas fa-user text-2xl"></i>
                        </div>
                    </template>
                    <div>
                        <h4 class="text-xl font-bold text-white" x-text="currentStudent?.name"></h4>
                        <template x-if="currentStudent?.realName">
                            <p class="text-slate-500 text-sm" x-text="currentStudent.realName"></p>
                        </template>
                        <span class="text-xs px-2 py-0.5 rounded bg-accent/20 text-accent" x-text="currentStudent?.level"></span>
                    </div>
                </div>
                <div class="space-y-3">
                    <div class="grid grid-cols-2 gap-3 p-3 bg-slate-800 rounded-xl" x-show="currentStudent?.phone || currentStudent?.email">
                        <div x-show="currentStudent?.phone">
                            <label class="text-xs text-slate-500">電話</label>
                            <a :href="'tel:' + currentStudent?.phone" class="text-white flex items-center gap-2 hover:text-accent">
                                <i class="fas fa-phone text-accent"></i>
                                <span x-text="currentStudent?.phone"></span>
                            </a>
                        </div>
                        <div x-show="currentStudent?.email">
                            <label class="text-xs text-slate-500">信箱</label>
                            <a :href="'mailto:' + currentStudent?.email" class="text-white flex items-center gap-2 hover:text-accent text-sm truncate">
                                <i class="fas fa-envelope text-accent"></i>
                                <span x-text="currentStudent?.email" class="truncate"></span>
                            </a>
                        </div>
                    </div>
                    <div x-show="currentStudent?.health" class="p-3 bg-slate-800 rounded-xl">
                        <label class="text-xs text-slate-500">健康狀況</label>
                        <p class="text-white text-sm" x-text="currentStudent?.health"></p>
                    </div>
                    <div x-show="currentStudent?.goals" class="p-3 bg-slate-800 rounded-xl">
                        <label class="text-xs text-slate-500">學習目標</label>
                        <p class="text-white text-sm" x-text="currentStudent?.goals"></p>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- 分頁導航 -->
    <?php if ($total_pages > 1): ?>
    <div class="mt-8 flex justify-center">
        <div class="flex items-center gap-2">
            <?php if ($page > 1): ?>
            <a href="?status=<?php echo urlencode($filter_status); ?>&page=<?php echo $page - 1; ?>" 
               class="px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-white transition-all">
                <i class="fas fa-chevron-left"></i>
            </a>
            <?php endif; ?>
            
            <?php
            $start_page = max(1, $page - 2);
            $end_page = min($total_pages, $page + 2);
            
            if ($start_page > 1): ?>
                <a href="?status=<?php echo urlencode($filter_status); ?>&page=1" 
                   class="px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-white transition-all">1</a>
                <?php if ($start_page > 2): ?>
                    <span class="px-2 text-slate-500">...</span>
                <?php endif; ?>
            <?php endif; ?>
            
            <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
            <a href="?status=<?php echo urlencode($filter_status); ?>&page=<?php echo $i; ?>" 
               class="px-4 py-2 rounded-lg transition-all <?php echo $i == $page ? 'bg-accent text-white' : 'bg-slate-800 hover:bg-slate-700 text-white'; ?>">
                <?php echo $i; ?>
            </a>
            <?php endfor; ?>
            
            <?php if ($end_page < $total_pages): ?>
                <?php if ($end_page < $total_pages - 1): ?>
                    <span class="px-2 text-slate-500">...</span>
                <?php endif; ?>
                <a href="?status=<?php echo urlencode($filter_status); ?>&page=<?php echo $total_pages; ?>" 
                   class="px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-white transition-all"><?php echo $total_pages; ?></a>
            <?php endif; ?>
            
            <?php if ($page < $total_pages): ?>
            <a href="?status=<?php echo urlencode($filter_status); ?>&page=<?php echo $page + 1; ?>" 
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

<?php require_once '../includes/footer.php'; ?>
