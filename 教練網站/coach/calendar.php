<?php
require_once '../config.php';
requireRole('coach');
require_once '../includes/header.php';

$coach_id = $_SESSION['user_id'];

// 取得教練的課程紀錄（已確認和待確認的預約）
$stmt = $pdo->prepare("
    SELECT b.*, s.start_time, s.end_time, s.duration_hours,
           u.name as student_name, u.nickname as student_nickname, u.phone as student_phone,
           v.name as venue_name, v.region, v.address
    FROM bookings b
    JOIN schedules s ON b.schedule_id = s.id
    JOIN users u ON b.student_id = u.id
    JOIN venues v ON s.venue_id = v.id
    WHERE s.coach_id = ? 
    AND s.start_time >= DATE_SUB(NOW(), INTERVAL 1 MONTH)
    ORDER BY s.start_time ASC
");
$stmt->execute([$coach_id]);
$bookings = $stmt->fetchAll();

// 取得教練開放的時段
$stmt = $pdo->prepare("
    SELECT s.*, v.name as venue_name
    FROM schedules s
    JOIN venues v ON s.venue_id = v.id
    WHERE s.coach_id = ? AND s.status = 'open' AND s.start_time >= NOW()
    ORDER BY s.start_time ASC
");
$stmt->execute([$coach_id]);
$open_slots = $stmt->fetchAll();

// 轉換為 JSON 供日曆使用
$events = [];

// 按日期和時段合併預約課程
$booking_groups = [];
foreach ($bookings as $booking) {
    $key = $booking['start_time'] . '_' . $booking['end_time'];
    if (!isset($booking_groups[$key])) {
        $booking_groups[$key] = [
            'start_time' => $booking['start_time'],
            'end_time' => $booking['end_time'],
            'venue_name' => $booking['venue_name'],
            'address' => $booking['address'],
            'bookings' => []
        ];
    }
    $student_display = $booking['student_nickname'] ?: $booking['student_name'];
    $student_real = ($booking['student_nickname'] && $booking['student_name'] && $booking['student_nickname'] !== $booking['student_name']) ? ' (' . $booking['student_name'] . ')' : '';
    $booking_groups[$key]['bookings'][] = [
        'id' => $booking['id'],
        'student' => $student_display . $student_real,
        'phone' => $booking['student_phone'],
        'status' => $booking['status']
    ];
}

// 生成日曆事件（合併後）
foreach ($booking_groups as $group) {
    $pending_count = 0;
    $confirmed_count = 0;
    foreach ($group['bookings'] as $b) {
        if ($b['status'] == 'pending') $pending_count++;
        if ($b['status'] == 'confirmed') $confirmed_count++;
    }
    
    // 決定顏色和標題
    if ($pending_count > 0 && $confirmed_count > 0) {
        $color = '#f59e0b'; // 有待確認就顯示黃色
        $title = '有課程';
    } elseif ($pending_count > 0) {
        $color = '#f59e0b';
        $title = '待確認';
    } elseif ($confirmed_count > 0) {
        $color = '#10b981';
        $title = '已預約';
    } else {
        $color = '#6366f1';
        $title = '已完成';
    }
    
    $events[] = [
        'id' => 'booking_group_' . md5($group['start_time']),
        'title' => $title,
        'start' => $group['start_time'],
        'end' => $group['end_time'],
        'color' => $color,
        'extendedProps' => [
            'type' => 'booking',
            'venue' => $group['venue_name'],
            'address' => $group['address'],
            'bookings' => $group['bookings'],
            'pendingCount' => $pending_count,
            'confirmedCount' => $confirmed_count
        ]
    ];
}

// 開放的時段 - 合併相鄰時段
$slot_groups = [];
foreach ($open_slots as $slot) {
    $date = date('Y-m-d', strtotime($slot['start_time']));
    $venue = $slot['venue_name'];
    $key = $date . '_' . $venue;
    
    if (!isset($slot_groups[$key])) {
        $slot_groups[$key] = [
            'date' => $date,
            'venue' => $venue,
            'slots' => []
        ];
    }
    $slot_groups[$key]['slots'][] = $slot;
}

foreach ($slot_groups as $group) {
    // 找出該日期該場地的最早和最晚時間
    $min_start = null;
    $max_end = null;
    $slot_count = count($group['slots']);
    
    foreach ($group['slots'] as $slot) {
        if ($min_start === null || $slot['start_time'] < $min_start) {
            $min_start = $slot['start_time'];
        }
        if ($max_end === null || $slot['end_time'] > $max_end) {
            $max_end = $slot['end_time'];
        }
    }
    
    $events[] = [
        'id' => 'slots_' . md5($group['date'] . $group['venue']),
        'title' => '可預約 (' . $slot_count . ')',
        'start' => $min_start,
        'end' => $max_end,
        'color' => '#475569',
        'extendedProps' => [
            'type' => 'open_slot',
            'venue' => $group['venue'],
            'slotCount' => $slot_count
        ]
    ];
}

// 統計數據
$stats = [
    'pending' => 0,
    'confirmed' => 0,
    'completed' => 0,
    'open_slots' => count($open_slots)
];
foreach ($bookings as $b) {
    if ($b['status'] == 'pending') $stats['pending']++;
    if ($b['status'] == 'confirmed') $stats['confirmed']++;
    if ($b['status'] == 'completed') $stats['completed']++;
}
?>

<!-- FullCalendar CSS -->
<link href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.css" rel="stylesheet">

<div class="container py-12">
    <!-- Header -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-8 gap-4">
        <div>
            <h1 class="text-3xl font-bold text-white flex items-center gap-3">
                <i class="fas fa-calendar-alt text-accent"></i>
                我的課程日曆
            </h1>
            <p class="text-slate-400 mt-2">查看所有課程安排和開放時段</p>
        </div>
        <div class="flex items-center gap-4">
            <a href="schedule.php" class="btn btn-primary px-6 py-3">
                <i class="fas fa-clock mr-2"></i> 管理時段
            </a>
        </div>
    </div>

    <!-- 統計卡片 -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-8">
        <div class="glass-card p-4 text-center">
            <div class="text-3xl font-bold text-amber-400"><?php echo $stats['pending']; ?></div>
            <div class="text-slate-400 text-sm">待確認</div>
        </div>
        <div class="glass-card p-4 text-center">
            <div class="text-3xl font-bold text-emerald-400"><?php echo $stats['confirmed']; ?></div>
            <div class="text-slate-400 text-sm">已確認</div>
        </div>
        <div class="glass-card p-4 text-center">
            <div class="text-3xl font-bold text-indigo-400"><?php echo $stats['completed']; ?></div>
            <div class="text-slate-400 text-sm">已完成</div>
        </div>
        <div class="glass-card p-4 text-center">
            <div class="text-3xl font-bold text-slate-400"><?php echo $stats['open_slots']; ?></div>
            <div class="text-slate-400 text-sm">開放時段</div>
        </div>
    </div>

    <!-- 圖例說明 -->
    <div class="flex flex-wrap gap-4 mb-6">
        <div class="flex items-center gap-2 text-sm">
            <span class="w-3 h-3 rounded-full bg-amber-500"></span>
            <span class="text-slate-400">待確認</span>
        </div>
        <div class="flex items-center gap-2 text-sm">
            <span class="w-3 h-3 rounded-full bg-emerald-500"></span>
            <span class="text-slate-400">已確認</span>
        </div>
        <div class="flex items-center gap-2 text-sm">
            <span class="w-3 h-3 rounded-full bg-indigo-500"></span>
            <span class="text-slate-400">已完成</span>
        </div>
        <div class="flex items-center gap-2 text-sm">
            <span class="w-3 h-3 rounded-full bg-red-500"></span>
            <span class="text-slate-400">已取消</span>
        </div>
        <div class="flex items-center gap-2 text-sm">
            <span class="w-3 h-3 rounded-full bg-slate-500"></span>
            <span class="text-slate-400">可預約時段</span>
        </div>
    </div>

    <!-- Calendar Container -->
    <div class="glass-card p-6">
        <div id="calendar"></div>
    </div>

    <!-- 即將到來的課程 -->
    <div class="mt-8">
        <h2 class="text-xl font-bold text-white mb-4 flex items-center gap-2">
            <i class="fas fa-clock text-accent"></i> 即將到來的課程
        </h2>
        <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-4">
            <?php 
            $upcoming = array_filter($bookings, function($b) {
                return in_array($b['status'], ['pending', 'confirmed']) && strtotime($b['start_time']) > time();
            });
            $upcoming = array_slice($upcoming, 0, 6);
            
            if (empty($upcoming)): ?>
                <div class="col-span-full text-center py-12 text-slate-500">
                    <i class="fas fa-calendar-times text-4xl mb-4"></i>
                    <p>目前沒有即將到來的課程</p>
                    <a href="schedule.php" class="inline-block mt-4 text-accent hover:text-accent/80">
                        <i class="fas fa-plus mr-1"></i> 開放更多時段
                    </a>
                </div>
            <?php else: ?>
                <?php foreach ($upcoming as $class): 
                    $student_display = $class['student_nickname'] ?: $class['student_name'];
                    $student_real = ($class['student_nickname'] && $class['student_name'] && $class['student_nickname'] !== $class['student_name']) ? $class['student_name'] : '';
                ?>
                    <div class="glass-card p-5 hover:border-accent/30 transition-all <?php echo $class['status'] == 'pending' ? 'border-l-4 border-l-amber-500' : 'border-l-4 border-l-emerald-500'; ?>">
                        <div class="flex items-start gap-4">
                            <div class="text-center bg-accent/10 rounded-xl p-3 min-w-[60px]">
                                <div class="text-2xl font-bold text-accent"><?php echo date('d', strtotime($class['start_time'])); ?></div>
                                <div class="text-xs text-slate-400"><?php echo date('n', strtotime($class['start_time'])); ?>月</div>
                            </div>
                            <div class="flex-1">
                                <div class="flex items-center gap-2">
                                    <span class="text-white font-bold"><?php echo htmlspecialchars($student_display); ?></span>
                                    <?php if ($class['status'] == 'pending'): ?>
                                    <span class="px-2 py-0.5 rounded-full bg-amber-500/20 text-amber-400 text-xs">待確認</span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-slate-400 text-sm mt-1">
                                    <i class="fas fa-clock mr-1"></i>
                                    <?php echo date('H:i', strtotime($class['start_time'])); ?> - <?php echo date('H:i', strtotime($class['end_time'])); ?>
                                </div>
                                <div class="text-slate-500 text-sm mt-1">
                                    <i class="fas fa-map-marker-alt mr-1"></i>
                                    <?php echo htmlspecialchars($class['venue_name']); ?>
                                </div>
                                <?php if ($class['student_phone']): ?>
                                <a href="tel:<?php echo htmlspecialchars($class['student_phone']); ?>" class="text-accent text-sm mt-1 inline-block hover:underline">
                                    <i class="fas fa-phone mr-1"></i><?php echo htmlspecialchars($class['student_phone']); ?>
                                </a>
                                <?php endif; ?>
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
        moreLinkClick: 'popover'
    });
    calendar.render();
    
    // Apply dark theme styles
    document.querySelectorAll('.fc').forEach(el => {
        el.style.setProperty('--fc-border-color', 'rgba(255,255,255,0.1)');
        el.style.setProperty('--fc-button-bg-color', '#1e293b');
        el.style.setProperty('--fc-button-border-color', 'rgba(255,255,255,0.1)');
        el.style.setProperty('--fc-button-hover-bg-color', '#334155');
        el.style.setProperty('--fc-button-hover-border-color', 'rgba(255,255,255,0.2)');
        el.style.setProperty('--fc-button-active-bg-color', '#ff6b35');
        el.style.setProperty('--fc-today-bg-color', 'rgba(255,107,53,0.1)');
        el.style.setProperty('--fc-page-bg-color', 'transparent');
        el.style.setProperty('--fc-neutral-bg-color', '#1e293b');
        el.style.setProperty('--fc-list-event-hover-bg-color', 'rgba(255,255,255,0.05)');
    });
});

function showEventDetail(event) {
    var props = event.extendedProps;
    var content = '';
    
    var statusLabels = {
        'pending': '<span class="px-2 py-1 rounded-full bg-amber-500/20 text-amber-400 text-xs">待確認</span>',
        'confirmed': '<span class="px-2 py-1 rounded-full bg-emerald-500/20 text-emerald-400 text-xs">已確認</span>',
        'completed': '<span class="px-2 py-1 rounded-full bg-indigo-500/20 text-indigo-400 text-xs">已完成</span>',
        'cancelled': '<span class="px-2 py-1 rounded-full bg-red-500/20 text-red-400 text-xs">已取消</span>',
        'rejected': '<span class="px-2 py-1 rounded-full bg-red-500/20 text-red-400 text-xs">已拒絕</span>'
    };
    
    if (props.type === 'booking') {
        // 顯示預約列表
        var bookingsList = '';
        if (props.bookings && props.bookings.length > 0) {
            bookingsList = '<div class="space-y-3 max-h-60 overflow-y-auto">';
            props.bookings.forEach(function(b) {
                bookingsList += `
                    <div class="bg-slate-800 rounded-lg p-3">
                        <div class="flex items-center justify-between mb-1">
                            <div class="text-white font-medium">${b.student}</div>
                            ${statusLabels[b.status] || ''}
                        </div>
                        <div class="flex items-center justify-between">
                            ${b.phone ? `<a href="tel:${b.phone}" class="text-accent text-xs hover:underline"><i class="fas fa-phone mr-1"></i>${b.phone}</a>` : '<span></span>'}
                            ${b.status === 'pending' ? `
                            <div class="flex gap-1">
                                <form method="POST" action="schedule.php" class="inline">
                                    <input type="hidden" name="action" value="confirm_booking">
                                    <input type="hidden" name="booking_id" value="${b.id}">
                                    <button type="submit" class="px-2.5 py-1 rounded-lg bg-emerald-500/20 text-emerald-400 text-xs font-bold hover:bg-emerald-500/30 transition-colors"><i class="fas fa-check mr-1"></i>確認</button>
                                </form>
                                <form method="POST" action="schedule.php" class="inline" onsubmit="return confirm('確定要拒絕此預約嗎？點數將退還給學員。');">
                                    <input type="hidden" name="action" value="reject_booking">
                                    <input type="hidden" name="booking_id" value="${b.id}">
                                    <button type="submit" class="px-2.5 py-1 rounded-lg bg-red-500/20 text-red-400 text-xs font-bold hover:bg-red-500/30 transition-colors"><i class="fas fa-times mr-1"></i>拒絕</button>
                                </form>
                            </div>
                            ` : ''}
                        </div>
                    </div>
                `;
            });
            bookingsList += '</div>';
        }
        
        var hasPending = props.pendingCount > 0;
        
        content = `
            <div class="space-y-4">
                <div class="flex items-center gap-3">
                    ${props.pendingCount > 0 ? `<span class="px-3 py-1 rounded-full bg-amber-500/20 text-amber-400 text-sm">${props.pendingCount} 待確認</span>` : ''}
                    ${props.confirmedCount > 0 ? `<span class="px-3 py-1 rounded-full bg-emerald-500/20 text-emerald-400 text-sm">${props.confirmedCount} 已確認</span>` : ''}
                </div>
                <div>
                    <div class="text-slate-400 text-sm mb-1">時間</div>
                    <div class="text-white">
                        ${event.start.toLocaleDateString('zh-TW', {year: 'numeric', month: 'long', day: 'numeric'})}
                        <span class="text-slate-500 mx-2">·</span>
                        ${event.start.toLocaleTimeString('zh-TW', {hour: '2-digit', minute: '2-digit'})} - 
                        ${event.end.toLocaleTimeString('zh-TW', {hour: '2-digit', minute: '2-digit'})}
                    </div>
                </div>
                <div>
                    <div class="text-slate-400 text-sm mb-1">場地</div>
                    <div class="text-white">${props.venue}</div>
                    <div class="text-slate-500 text-sm">${props.address || ''}</div>
                </div>
                <div>
                    <div class="text-slate-400 text-sm mb-2">學員名單</div>
                    ${bookingsList}
                </div>
                ${hasPending ? `
                <div class="pt-4 border-t border-white/10">
                    <a href="schedule.php" class="btn btn-primary w-full text-center">
                        <i class="fas fa-check mr-2"></i>前往確認預約
                    </a>
                </div>
                ` : ''}
            </div>
        `;
    } else {
        content = `
            <div class="space-y-4">
                <div class="flex items-center justify-between">
                    <span class="text-slate-400">類型</span>
                    <span class="px-2 py-1 rounded-full bg-slate-500/20 text-slate-400 text-xs">可預約時段</span>
                </div>
                <div>
                    <div class="text-slate-400 text-sm mb-1">時間範圍</div>
                    <div class="text-white">
                        ${event.start.toLocaleDateString('zh-TW', {year: 'numeric', month: 'long', day: 'numeric'})}
                        <br>
                        ${event.start.toLocaleTimeString('zh-TW', {hour: '2-digit', minute: '2-digit'})} - 
                        ${event.end.toLocaleTimeString('zh-TW', {hour: '2-digit', minute: '2-digit'})}
                    </div>
                </div>
                <div>
                    <div class="text-slate-400 text-sm mb-1">場地</div>
                    <div class="text-white">${props.venue}</div>
                </div>
                <div class="bg-slate-800 rounded-lg p-4 text-center">
                    <div class="text-2xl font-bold text-slate-300 mb-1">${props.slotCount || 1}</div>
                    <div class="text-slate-500 text-sm">個可預約時段</div>
                </div>
                <div class="text-center text-slate-500 text-sm">
                    <i class="fas fa-clock mr-1"></i>等待學員預約中
                </div>
            </div>
        `;
    }
    
    document.getElementById('modalContent').innerHTML = content;
    document.getElementById('eventModal').classList.remove('hidden');
    document.getElementById('eventModal').classList.add('flex');
}

function closeModal() {
    document.getElementById('eventModal').classList.add('hidden');
    document.getElementById('eventModal').classList.remove('flex');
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
    background: rgba(255, 107, 53, 0.1) !important;
}
.fc .fc-button {
    border-radius: 0.5rem !important;
    font-weight: 500 !important;
}
.fc .fc-button-primary:not(:disabled).fc-button-active {
    background-color: #ff6b35 !important;
    border-color: #ff6b35 !important;
}
.fc-theme-standard td, .fc-theme-standard th {
    border-color: rgba(255,255,255,0.1) !important;
}
.fc-event {
    border-radius: 0.375rem !important;
    padding: 2px 4px !important;
    font-size: 0.75rem !important;
}
.fc-popover {
    background: #1e293b !important;
    border: 1px solid rgba(255,255,255,0.15) !important;
    border-radius: 0.75rem !important;
    box-shadow: 0 20px 40px rgba(0,0,0,0.5) !important;
    overflow: hidden;
}
.fc-popover .fc-popover-header {
    background: #0f172a !important;
    color: #e2e8f0 !important;
    padding: 8px 12px !important;
    font-weight: 600 !important;
}
.fc-popover .fc-popover-body {
    background: #1e293b !important;
    padding: 6px !important;
}
.fc-more-link {
    color: #ff6b35 !important;
    font-weight: 600 !important;
}
</style>

<?php require_once '../includes/footer.php'; ?>
