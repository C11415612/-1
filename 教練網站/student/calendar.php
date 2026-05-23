<?php
require_once '../config.php';
requireRole('student');
// 自訂時間段（預設：當月 1 號 ~ 下月底）
$cal_from = $_GET['from'] ?? date('Y-m-01');
$cal_to   = $_GET['to']   ?? date('Y-m-t', strtotime('+1 month'));
// 安全驗證日期格式
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $cal_from)) $cal_from = date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $cal_to))   $cal_to   = date('Y-m-t', strtotime('+1 month'));

require_once '../includes/header.php';

// 取得學員的預約紀錄（依自訂時間段）
$stmt = $pdo->prepare("
    SELECT b.*, s.start_time, s.end_time, 
           u.nickname as coach_nickname, u.name as coach_name, u.avatar as coach_avatar,
           v.name as venue_name, v.region, v.address
    FROM bookings b
    JOIN schedules s ON b.schedule_id = s.id
    JOIN users u ON s.coach_id = u.id
    JOIN venues v ON s.venue_id = v.id
    WHERE b.student_id = ? 
    AND DATE(s.start_time) >= ? AND DATE(s.start_time) <= ?
    ORDER BY s.start_time ASC
");
$stmt->execute([$_SESSION['user_id'], $cal_from, $cal_to]);
$bookings = $stmt->fetchAll();

// 轉換為 JSON 供日曆使用
$events = [];
foreach ($bookings as $booking) {
    $color = '#10b981'; // 綠色 - 已預約/已確認
    $title = '已預約';
    
    if ($booking['status'] == 'pending') {
        $color = '#f59e0b'; // 黃色 - 待確認
        $title = '待確認';
    } elseif ($booking['status'] == 'completed') {
        $color = '#6366f1'; // 紫色 - 已完成
        $title = '已完成';
    } elseif ($booking['status'] == 'cancelled') {
        $color = '#ef4444'; // 紅色 - 已取消
        $title = '已取消';
    } elseif ($booking['status'] == 'confirmed' || $booking['status'] == 'reserved') {
        $color = '#10b981';
        $title = '已預約';
    }
    
    $events[] = [
        'id' => $booking['id'],
        'title' => $title,
        'start' => $booking['start_time'],
        'end' => $booking['end_time'],
        'color' => $color,
        'extendedProps' => [
            'coach' => $booking['coach_nickname'] ?: $booking['coach_name'],
            'coachRealName' => ($booking['coach_nickname'] && $booking['coach_name'] && $booking['coach_nickname'] !== $booking['coach_name']) ? $booking['coach_name'] : '',
            'coachAvatar' => $booking['coach_avatar'],
            'venue' => $booking['venue_name'],
            'address' => $booking['address'],
            'region' => $booking['region'],
            'status' => $booking['status']
        ]
    ];
}

// 取得學員資料
$stmt = $pdo->prepare("SELECT credits FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

$status_labels = [
    'pending' => '待確認',
    'reserved' => '已預約',
    'confirmed' => '已確認',
    'in_progress' => '進行中',
    'completed' => '已完成',
    'cancelled' => '已取消',
    'rejected' => '已拒絕',
    'noshow' => '未出席'
];
?>

<!-- FullCalendar CSS -->
<link href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.css" rel="stylesheet">

<div class="container py-12">
    <!-- Header -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-8 gap-4">
        <div>
            <h1 class="text-3xl font-bold text-white flex items-center gap-3">
                <i class="fas fa-calendar-alt text-green-400"></i>
                我的課程日曆
            </h1>
            <p class="text-slate-400 mt-2">一目了然查看所有預約課程</p>
        </div>
        <div class="flex items-center gap-4">
            <div class="bg-gradient-to-r from-slate-800 to-slate-900 px-6 py-3 rounded-xl border border-white/10 flex items-center gap-3 shadow-lg">
                <span class="text-slate-400 text-sm">目前點數</span>
                <span class="text-3xl font-bold text-accent"><?php echo $user['credits']; ?></span>
                <span class="text-slate-500 text-xs self-end mb-1">點</span>
            </div>
            <a href="booking.php" class="btn btn-primary px-6 py-3">
                <i class="fas fa-plus mr-2"></i> 預約課程
            </a>
        </div>
    </div>

    <!-- 時間段篩選 -->
    <form method="GET" class="glass-card p-4 mb-6">
        <div class="flex flex-wrap items-end gap-4">
            <div class="flex-1 min-w-[140px]">
                <label class="block text-xs text-slate-400 mb-1.5 font-medium"><i class="fas fa-calendar-day mr-1 text-accent"></i>開始日期</label>
                <input type="date" name="from" id="cal_from" value="<?php echo $cal_from; ?>" class="w-full bg-slate-800 border border-white/10 rounded-lg px-3 py-2 text-white text-sm focus:border-accent focus:outline-none">
            </div>
            <div class="flex-1 min-w-[140px]">
                <label class="block text-xs text-slate-400 mb-1.5 font-medium"><i class="fas fa-calendar-day mr-1 text-accent"></i>結束日期</label>
                <input type="date" name="to" id="cal_to" value="<?php echo $cal_to; ?>" class="w-full bg-slate-800 border border-white/10 rounded-lg px-3 py-2 text-white text-sm focus:border-accent focus:outline-none">
            </div>
            <button type="submit" class="btn btn-primary px-5 py-2"><i class="fas fa-search mr-1"></i>查詢</button>
            <a href="calendar.php" class="btn btn-outline px-4 py-2" title="重置"><i class="fas fa-redo"></i></a>
            <div class="flex gap-2 ml-auto">
                <a href="?from=<?php echo date('Y-m-01', strtotime('-1 month')); ?>&to=<?php echo date('Y-m-t', strtotime('-1 month')); ?>" class="px-3 py-2 rounded-lg bg-slate-700 text-slate-300 text-xs hover:bg-slate-600 transition-colors">上個月</a>
                <a href="?from=<?php echo date('Y-m-01'); ?>&to=<?php echo date('Y-m-t'); ?>" class="px-3 py-2 rounded-lg bg-slate-700 text-slate-300 text-xs hover:bg-slate-600 transition-colors">本月</a>
                <a href="?from=<?php echo date('Y-m-01', strtotime('-3 month')); ?>&to=<?php echo date('Y-m-t'); ?>" class="px-3 py-2 rounded-lg bg-slate-700 text-slate-300 text-xs hover:bg-slate-600 transition-colors">近三月</a>
                <a href="?from=<?php echo date('Y-01-01'); ?>&to=<?php echo date('Y-12-31'); ?>" class="px-3 py-2 rounded-lg bg-slate-700 text-slate-300 text-xs hover:bg-slate-600 transition-colors">今年</a>
            </div>
        </div>
        <div class="mt-2 text-xs text-slate-500"><i class="fas fa-info-circle mr-1"></i>目前顯示 <?php echo $cal_from; ?> 至 <?php echo $cal_to; ?> 的課程</div>
    </form>

    <!-- 圖例說明 -->
    <div class="flex flex-wrap gap-4 mb-6">
        <div class="flex items-center gap-2 text-sm">
            <span class="w-3 h-3 rounded-full bg-green-500"></span>
            <span class="text-slate-400">已預約</span>
        </div>
        <div class="flex items-center gap-2 text-sm">
            <span class="w-3 h-3 rounded-full bg-amber-500"></span>
            <span class="text-slate-400">進行中</span>
        </div>
        <div class="flex items-center gap-2 text-sm">
            <span class="w-3 h-3 rounded-full bg-indigo-500"></span>
            <span class="text-slate-400">已完成</span>
        </div>
        <div class="flex items-center gap-2 text-sm">
            <span class="w-3 h-3 rounded-full bg-red-500"></span>
            <span class="text-slate-400">已取消</span>
        </div>
    </div>

    <!-- Calendar Container -->
    <div class="glass-card p-6">
        <div id="calendar"></div>
    </div>

    <!-- Upcoming Classes -->
    <div class="mt-8">
        <h2 class="text-xl font-bold text-white mb-4 flex items-center gap-2">
            <i class="fas fa-clock text-blue-400"></i> 即將到來的課程
        </h2>
        <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-4">
            <?php 
            $upcoming = array_filter($bookings, function($b) {
                return in_array($b['status'], ['reserved', 'confirmed', 'pending']) && strtotime($b['start_time']) > time();
            });
            $upcoming = array_slice($upcoming, 0, 6);
            
            if (empty($upcoming)): ?>
                <div class="col-span-full text-center py-12 text-slate-500">
                    <i class="fas fa-calendar-times text-4xl mb-4"></i>
                    <p>目前沒有即將到來的課程</p>
                    <a href="booking.php" class="inline-block mt-4 text-green-400 hover:text-green-300">
                        <i class="fas fa-plus mr-1"></i> 立即預約
                    </a>
                </div>
            <?php else: ?>
                <?php foreach ($upcoming as $class): ?>
                    <div class="glass-card p-5 hover:border-green-500/30 transition-all">
                        <div class="flex items-start gap-4">
                            <div class="text-center bg-green-500/10 rounded-xl p-3 min-w-[60px]">
                                <div class="text-2xl font-bold text-green-400"><?php echo date('d', strtotime($class['start_time'])); ?></div>
                                <div class="text-xs text-slate-400"><?php echo date('n', strtotime($class['start_time'])); ?>月</div>
                            </div>
                            <div class="flex-1">
                                <div class="text-white font-bold"><?php echo htmlspecialchars($class['coach_nickname'] ?: $class['coach_name']); ?></div>
                                <?php if ($class['coach_nickname'] && $class['coach_name'] && $class['coach_nickname'] !== $class['coach_name']): ?>
                                    <div class="text-slate-500 text-xs"><?php echo htmlspecialchars($class['coach_name']); ?></div>
                                <?php endif; ?>
                                <div class="text-slate-400 text-sm mt-1">
                                    <i class="fas fa-clock mr-1"></i>
                                    <?php echo date('H:i', strtotime($class['start_time'])); ?> - <?php echo date('H:i', strtotime($class['end_time'])); ?>
                                </div>
                                <div class="text-slate-500 text-sm mt-1">
                                    <i class="fas fa-map-marker-alt mr-1"></i>
                                    <?php echo htmlspecialchars($class['venue_name']); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Event Detail Modal -->
<div id="eventModal" class="fixed inset-0 z-50 hidden items-center justify-center p-4">
    <div class="absolute inset-0 bg-black/80 backdrop-blur-sm" onclick="closeModal()"></div>
    <div class="relative w-full max-w-md bg-slate-900 border border-white/10 rounded-2xl shadow-2xl overflow-hidden">
        <div class="p-6 border-b border-white/10 flex justify-between items-center bg-slate-800">
            <h3 class="text-xl font-bold text-white">課程詳情</h3>
            <button onclick="closeModal()" class="text-slate-400 hover:text-white">
                <i class="fas fa-times text-xl"></i>
            </button>
        </div>
        <div class="p-6" id="modalContent">
            <!-- Content will be injected here -->
        </div>
    </div>
</div>

<!-- FullCalendar JS -->
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var calendarEl = document.getElementById('calendar');
    var calendar = new FullCalendar.Calendar(calendarEl, {
        initialView: 'dayGridMonth',
        initialDate: '<?php echo $cal_from; ?>',
        locale: 'zh-tw',
        headerToolbar: {
            left: 'prev,next today',
            center: 'title',
            right: 'dayGridMonth,timeGridWeek,listWeek'
        },
        buttonText: {
            today: '今天',
            month: '月',
            week: '週',
            list: '列表'
        },
        events: <?php echo json_encode($events); ?>,
        eventClick: function(info) {
            showEventDetail(info.event);
        },
        eventDidMount: function(info) {
            info.el.style.cursor = 'pointer';
        },
        height: 'auto',
        dayMaxEvents: 3,
        moreLinkClick: 'popover',
        moreLinkClassNames: ['fc-more-link-custom']
    });
    calendar.render();
    
    // Apply dark theme styles
    document.querySelectorAll('.fc').forEach(el => {
        el.style.setProperty('--fc-border-color', 'rgba(255,255,255,0.1)');
        el.style.setProperty('--fc-button-bg-color', '#1e293b');
        el.style.setProperty('--fc-button-border-color', 'rgba(255,255,255,0.1)');
        el.style.setProperty('--fc-button-hover-bg-color', '#334155');
        el.style.setProperty('--fc-button-hover-border-color', 'rgba(255,255,255,0.2)');
        el.style.setProperty('--fc-button-active-bg-color', '#10b981');
        el.style.setProperty('--fc-today-bg-color', 'rgba(16,185,129,0.1)');
        el.style.setProperty('--fc-page-bg-color', 'transparent');
        el.style.setProperty('--fc-neutral-bg-color', '#1e293b');
        el.style.setProperty('--fc-list-event-hover-bg-color', 'rgba(255,255,255,0.05)');
    });
});

function showEventDetail(event) {
    var props = event.extendedProps;
    var statusLabels = {
        'pending': '<span class="px-3 py-1 rounded-full bg-amber-500/20 text-amber-400 text-sm font-medium">待確認</span>',
        'reserved': '<span class="px-3 py-1 rounded-full bg-green-500/20 text-green-400 text-sm font-medium">已預約</span>',
        'confirmed': '<span class="px-3 py-1 rounded-full bg-green-500/20 text-green-400 text-sm font-medium">已確認</span>',
        'in_progress': '<span class="px-3 py-1 rounded-full bg-amber-500/20 text-amber-400 text-sm font-medium">進行中</span>',
        'completed': '<span class="px-3 py-1 rounded-full bg-indigo-500/20 text-indigo-400 text-sm font-medium">已完成</span>',
        'cancelled': '<span class="px-3 py-1 rounded-full bg-red-500/20 text-red-400 text-sm font-medium">已取消</span>'
    };
    
    var regionLabels = {
        'north': '北部',
        'central': '中部', 
        'south': '南部',
        'east': '東部'
    };
    
    var content = `
        <div class="space-y-4">
            <div class="flex items-center justify-center">
                ${statusLabels[props.status] || props.status}
            </div>
            
            <div class="bg-slate-800 rounded-xl p-4">
                <div class="flex items-center gap-3 mb-3">
                    <div class="w-12 h-12 rounded-full bg-slate-700 flex items-center justify-center text-slate-400">
                        ${props.coachAvatar ? `<img src="/assets/images/${props.coachAvatar}" class="w-12 h-12 rounded-full object-cover">` : '<i class="fas fa-user text-xl"></i>'}
                    </div>
                    <div>
                        <div class="text-white font-bold">${props.coach}</div>
                        <div class="text-slate-500 text-sm">教練</div>
                    </div>
                </div>
            </div>
            
            <div class="grid grid-cols-2 gap-3">
                <div class="bg-slate-800/50 rounded-lg p-3">
                    <div class="text-slate-500 text-xs mb-1"><i class="fas fa-calendar mr-1"></i>日期</div>
                    <div class="text-white font-medium">${event.start.toLocaleDateString('zh-TW', {month: 'long', day: 'numeric'})}</div>
                </div>
                <div class="bg-slate-800/50 rounded-lg p-3">
                    <div class="text-slate-500 text-xs mb-1"><i class="fas fa-clock mr-1"></i>時間</div>
                    <div class="text-white font-medium">${event.start.toLocaleTimeString('zh-TW', {hour: '2-digit', minute: '2-digit'})} - ${event.end.toLocaleTimeString('zh-TW', {hour: '2-digit', minute: '2-digit'})}</div>
                </div>
            </div>
            
            <div class="bg-slate-800/50 rounded-lg p-3">
                <div class="text-slate-500 text-xs mb-1"><i class="fas fa-map-marker-alt mr-1"></i>場地</div>
                <div class="text-white font-medium">${props.venue}</div>
                <div class="text-slate-500 text-sm">${props.address || ''}</div>
            </div>
            
            ${props.status === 'pending' ? `
            <div class="text-center text-amber-400 text-sm bg-amber-500/10 rounded-lg p-3">
                <i class="fas fa-hourglass-half mr-1"></i>等待教練確認中
            </div>
            ` : ''}
        </div>
    `;
    
    document.getElementById('modalContent').innerHTML = content;
    document.getElementById('eventModal').classList.remove('hidden');
    document.getElementById('eventModal').classList.add('flex');
}

function closeModal() {
    document.getElementById('eventModal').classList.add('hidden');
    document.getElementById('eventModal').classList.remove('flex');
}

// 日期範圍驗證：結束日期不能早於開始日期
const calFrom = document.getElementById('cal_from');
const calTo = document.getElementById('cal_to');
if (calFrom && calTo) {
    calFrom.addEventListener('change', function() {
        if (this.value) {
            calTo.min = this.value;
            if (calTo.value && calTo.value < this.value) {
                calTo.value = this.value;
            }
        }
    });
    calTo.addEventListener('change', function() {
        if (calFrom.value && this.value < calFrom.value) {
            alert('結束日期不能早於開始日期');
            this.value = calFrom.value;
        }
    });
    if (calFrom.value) {
        calTo.min = calFrom.value;
    }
}
</script>

<style>
.fc {
    color: #e2e8f0;
}
.fc .fc-toolbar-title {
    color: white;
    font-weight: bold;
}
.fc .fc-col-header-cell-cushion,
.fc .fc-daygrid-day-number {
    color: #94a3b8;
}
.fc .fc-daygrid-day.fc-day-today {
    background: rgba(16, 185, 129, 0.1) !important;
}
.fc .fc-button {
    border-radius: 0.5rem !important;
    font-weight: 500 !important;
}
.fc .fc-button-primary:not(:disabled).fc-button-active {
    background-color: #10b981 !important;
    border-color: #10b981 !important;
}
.fc-theme-standard td, .fc-theme-standard th {
    border-color: rgba(255,255,255,0.1) !important;
}
.fc-event {
    border-radius: 0.375rem !important;
    padding: 2px 4px !important;
    font-size: 0.75rem !important;
}

/* Fix more link popover z-index and styling */
.fc .fc-popover {
    z-index: 9999 !important;
    background-color: #1e293b !important;
    border: 1px solid rgba(255, 255, 255, 0.1) !important;
    border-radius: 0.75rem !important;
    box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.5), 0 10px 10px -5px rgba(0, 0, 0, 0.4) !important;
}
.fc .fc-popover-header {
    background-color: #334155 !important;
    border-bottom: 1px solid rgba(255, 255, 255, 0.1) !important;
    color: white !important;
    padding: 0.75rem 1rem !important;
    border-radius: 0.75rem 0.75rem 0 0 !important;
}
.fc .fc-popover-body {
    padding: 0.5rem !important;
    max-height: 300px !important;
    overflow-y: auto !important;
}
.fc .fc-popover-close {
    color: #94a3b8 !important;
    opacity: 1 !important;
}
.fc .fc-popover-close:hover {
    color: white !important;
}
.fc .fc-more-link {
    color: #10b981 !important;
    font-weight: 600 !important;
}
.fc .fc-more-link:hover {
    color: #059669 !important;
}
</style>

<?php require_once '../includes/footer.php'; ?>
