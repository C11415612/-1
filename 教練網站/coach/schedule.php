<?php
require_once '../config.php';
requireRole('coach');

// POST-redirect-GET: 顯示上次操作結果
$message = $_SESSION['schedule_message'] ?? '';
$error = $_SESSION['schedule_error'] ?? '';
unset($_SESSION['schedule_message'], $_SESSION['schedule_error']);

$coach_id = $_SESSION['user_id'];

// 處理 POST 請求
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';
    
    try {
        // 新增單一時段
        if ($action == 'add_schedule') {
            $date = $_POST['date'];
            $start = $_POST['start_time'];
            $duration = floatval($_POST['duration']);
            $venue = intval($_POST['venue_id']);
            $start_dt = "$date $start:00";
            $end_dt = date('Y-m-d H:i:s', strtotime($start_dt) + ($duration * 3600));
            
            if ($duration < 0.5 || $duration > 23) {
                $error = '課程時長必須在30分鐘至23小時之間';
            } else {
                $pdo->prepare("INSERT INTO schedules (coach_id, venue_id, start_time, end_time, duration_hours, status) VALUES (?, ?, ?, ?, ?, 'open')")
                    ->execute([$coach_id, $venue, $start_dt, $end_dt, $duration]);
                $message = '排程新增成功！';
            }
        }
        
        // 批次新增時段（範圍時間）
        elseif ($action == 'add_range') {
            $date = $_POST['date'];
            $start = $_POST['range_start'];
            $end = $_POST['range_end'];
            $venue = intval($_POST['venue_id']);
            $slot_duration = floatval($_POST['slot_duration'] ?? 0.5);
            
            $start_ts = strtotime("$date $start");
            $end_ts = strtotime("$date $end");
            $count = 0;
            
            while ($start_ts < $end_ts) {
                $slot_end_ts = $start_ts + ($slot_duration * 3600);
                if ($slot_end_ts > $end_ts) break;
                
                $pdo->prepare("INSERT INTO schedules (coach_id, venue_id, start_time, end_time, duration_hours, status) VALUES (?, ?, ?, ?, ?, 'open')")
                    ->execute([$coach_id, $venue, date('Y-m-d H:i:s', $start_ts), date('Y-m-d H:i:s', $slot_end_ts), $slot_duration]);
                $count++;
                $start_ts = $slot_end_ts;
            }
            $message = "已新增 $count 個時段！";
        }
        
        // 複製某天時段到其他日期
        elseif ($action == 'copy_day') {
            $source_date = $_POST['source_date'];
            $copy_mode = $_POST['copy_mode'] ?? 'single';
            $target_dates = [];
            
            // 根據模式取得目標日期
            if ($copy_mode == 'single' && !empty($_POST['single_target'])) {
                $target_dates[] = $_POST['single_target'];
            } elseif ($copy_mode == 'range' && !empty($_POST['range_start']) && !empty($_POST['range_end'])) {
                $start = strtotime($_POST['range_start']);
                $end = strtotime($_POST['range_end']);
                while ($start <= $end) {
                    $target_dates[] = date('Y-m-d', $start);
                    $start = strtotime('+1 day', $start);
                }
            }
            
            if (empty($target_dates)) {
                $error = '請選擇要複製到哪天';
            } else {
                // 取得來源日期的時段
                $stmt = $pdo->prepare("SELECT venue_id, TIME(start_time) as start_t, TIME(end_time) as end_t, duration_hours FROM schedules WHERE coach_id = ? AND DATE(start_time) = ? AND status = 'open'");
                $stmt->execute([$coach_id, $source_date]);
                $source_slots = $stmt->fetchAll();
                
                $count = 0;
                foreach ($target_dates as $target_date) {
                    foreach ($source_slots as $slot) {
                        $start_dt = "$target_date " . $slot['start_t'];
                        $end_dt = "$target_date " . $slot['end_t'];
                        $pdo->prepare("INSERT INTO schedules (coach_id, venue_id, start_time, end_time, duration_hours, status) VALUES (?, ?, ?, ?, ?, 'open')")
                            ->execute([$coach_id, $slot['venue_id'], $start_dt, $end_dt, $slot['duration_hours']]);
                        $count++;
                    }
                }
                $message = "已複製 $count 個時段到 " . count($target_dates) . " 天";
            }
        }
        
        // 刪除時段
        elseif ($action == 'delete_schedule') {
            $schedule_id = intval($_POST['schedule_id']);
            $pdo->prepare("DELETE FROM schedules WHERE id = ? AND coach_id = ? AND status = 'open'")->execute([$schedule_id, $coach_id]);
            $message = '時段已刪除';
        }
        
        // 同意預約
        elseif ($action == 'confirm_booking') {
            $booking_id = intval($_POST['booking_id']);
            $pdo->prepare("
                UPDATE bookings SET status = 'confirmed', confirmed_at = NOW() 
                WHERE id = ? AND status = 'pending'
                AND schedule_id IN (SELECT id FROM schedules WHERE coach_id = ?)
            ")->execute([$booking_id, $coach_id]);
            
            // 取得學員資訊發送郵件
            $stmt = $pdo->prepare("
                SELECT b.*, u.email, u.name as student_name, s.start_time, s.end_time, v.name as venue_name
                FROM bookings b
                JOIN users u ON b.student_id = u.id
                JOIN schedules s ON b.schedule_id = s.id
                JOIN venues v ON s.venue_id = v.id
                WHERE b.id = ?
            ");
            $stmt->execute([$booking_id]);
            $booking = $stmt->fetch();
            
            if ($booking) {
                $weekdays = ['日','一','二','三','四','五','六'];
                $c_date = date('m/d', strtotime($booking['start_time'])) . '(' . $weekdays[date('w', strtotime($booking['start_time']))] . ')';
                $c_time = date('H:i', strtotime($booking['start_time'])) . '-' . date('H:i', strtotime($booking['end_time']));
                $coach_display = $_SESSION['name'] ?? '教練';
                
                // 系統通知：通知學員
                sendNotification(
                    $booking['student_id'],
                    'booking_confirmed',
                    '教練已確認課程',
                    "教練 {$coach_display} 已確認您 {$c_date} {$c_time} 於 {$booking['venue_name']} 的課程，請準時出席！",
                    '/student/booking.php'
                );
            }
            if ($booking && $booking['email']) {
                $weekdays = $weekdays ?? ['日','一','二','三','四','五','六'];
                $subject = "【風行網球】您的課程預約已確認";
                $body = "親愛的 {$booking['student_name']} 您好，\n\n";
                $body .= "您的課程預約已被教練確認：\n\n";
                $weekdays = ['日','一','二','三','四','五','六'];
                $body .= "📅 日期：" . date('Y/m/d', strtotime($booking['start_time'])) . " (" . $weekdays[date('w', strtotime($booking['start_time']))] . ")\n";
                $body .= "⏰ 時間：" . date('H:i', strtotime($booking['start_time'])) . " - " . date('H:i', strtotime($booking['end_time'])) . "\n";
                $body .= "📍 地點：{$booking['venue_name']}\n\n";
                $body .= "請準時出席，謝謝！\n\n風行網球團隊";
                sendEmail($booking['email'], $subject, $body);
                
                // 發送郵件通知教練自己
                $coach_email = $_SESSION['email'] ?? '';
                if ($coach_email) {
                    $subject_coach = "【風行網球】預約確認通知";
                    $body_coach = "親愛的教練您好，\n\n";
                    $body_coach .= "您已確認以下預約：\n\n";
                    $body_coach .= "👤 學員：{$booking['student_name']}\n";
                    $body_coach .= "📅 日期：" . date('Y/m/d', strtotime($booking['start_time'])) . "\n";
                    $body_coach .= "⏰ 時間：" . date('H:i', strtotime($booking['start_time'])) . " - " . date('H:i', strtotime($booking['end_time'])) . "\n";
                    $body_coach .= "📍 地點：{$booking['venue_name']}\n\n";
                    $body_coach .= "請準時出席，謝謝！\n\n風行網球團隊";
                    sendEmail($coach_email, $subject_coach, $body_coach);
                }
            }
            $_SESSION['schedule_message'] = '已確認預約';
            header('Location: schedule.php');
            exit;
        }
        
        // 拒絕/取消預約
        elseif ($action == 'reject_booking') {
            $booking_id = intval($_POST['booking_id']);
            $reason = trim($_POST['cancel_reason'] ?? '');
            
            if ($reason === '') {
                $error = '請填寫取消原因。';
            } else {
            // 先取得預約資訊（僅限本教練、pending/confirmed 狀態，防止重複退款）
            $stmt = $pdo->prepare("
                SELECT b.schedule_id, b.student_id, b.credits_deducted, s.start_time, s.end_time, s.coach_id, s.venue_id
                FROM bookings b
                JOIN schedules s ON b.schedule_id = s.id
                WHERE b.id = ? AND s.coach_id = ? AND b.status IN ('pending', 'reserved', 'confirmed')
            ");
            $stmt->execute([$booking_id, $coach_id]);
            $b = $stmt->fetch();
            
            if (!$b) {
                $error = '此預約已被取消或不存在。';
            } else {
            
            $pdo->beginTransaction();
            
            $pdo->prepare("UPDATE bookings SET status = 'rejected', cancel_reason = ?, cancelled_by = 'coach', cancelled_by_user_id = ?, cancelled_at = NOW() WHERE id = ? AND status IN ('pending','reserved','confirmed')")
                ->execute([$reason, $coach_id, $booking_id]);
            
            // 釋放合併的時段記錄
            $pdo->prepare("UPDATE schedules SET status = 'open' WHERE id = ?")->execute([$b['schedule_id']]);
            
            // 釋放原始 30 分鐘時段
            $pdo->prepare("
                UPDATE schedules SET status = 'open' 
                WHERE coach_id = ? AND venue_id = ? AND status = 'booked'
                AND start_time >= ? AND end_time <= ?
                AND id != ?
            ")->execute([
                $b['coach_id'], $b['venue_id'],
                $b['start_time'], $b['end_time'],
                $b['schedule_id']
            ]);
            
            // 退還學員點數：優先使用記錄的扣除金額，無記錄時才重新計算
            if (!empty($b['credits_deducted']) && $b['credits_deducted'] > 0) {
                $credits_to_refund = (float)$b['credits_deducted'];
            } else {
                $rate_stmt = $pdo->prepare("SELECT COALESCE(base_hourly_rate, 1500) FROM coach_profiles WHERE user_id = ?");
                $rate_stmt->execute([$b['coach_id']]);
                $hourly_rate = (float)$rate_stmt->fetchColumn() ?: 1500;
                $refund_start = strtotime($b['start_time']);
                $refund_end = strtotime($b['end_time']);
                $slot_count = max(1, ($refund_end - $refund_start) / 1800);
                $duration_hours = $slot_count * 0.5;
                $venue_cost = calculateVenueFee($b['venue_id'], $b['start_time'], $duration_hours);
                $coach_fee_refund = $duration_hours * $hourly_rate;
                $credits_to_refund = round($coach_fee_refund + $venue_cost['total'], 2);
            }
            
            $pdo->prepare("UPDATE users SET credits = credits + ? WHERE id = ?")->execute([$credits_to_refund, $b['student_id']]);
            
            $pdo->commit();
            
            // 取得預約詳細資訊用於通知
            $stmt = $pdo->prepare("
                SELECT b.*, u.email, u.name as student_name, s.start_time, s.end_time, v.name as venue_name
                FROM bookings b
                JOIN users u ON b.student_id = u.id
                JOIN schedules s ON b.schedule_id = s.id
                JOIN venues v ON s.venue_id = v.id
                WHERE b.id = ?
            ");
            $stmt->execute([$booking_id]);
            $booking = $stmt->fetch();
            
            if ($booking) {
                $weekdays_n = ['日','一','二','三','四','五','六'];
                $date_str_n = date('m/d', strtotime($booking['start_time'])) . '(' . $weekdays_n[date('w', strtotime($booking['start_time']))] . ')';
                $time_str_n = date('H:i', strtotime($booking['start_time'])) . '-' . date('H:i', strtotime($booking['end_time']));
                $coach_name_n = $_SESSION['name'] ?? '教練';
                
                // 系統通知：通知學員
                sendNotification(
                    $b['student_id'],
                    'booking_rejected',
                    '教練取消課程',
                    "教練 {$coach_name_n} 取消了您 {$date_str_n} {$time_str_n} 於 {$booking['venue_name']} 的課程" . ($reason ? "，原因：{$reason}" : '') . "。已退還 " . number_format($credits_to_refund) . " 點。",
                    '/student/booking.php'
                );
                
                // 系統通知：通知教練自己（確認紀錄）
                sendNotification(
                    $coach_id,
                    'booking_rejected',
                    '已取消學員課程',
                    "您已取消學員 {$booking['student_name']} 於 {$date_str_n} {$time_str_n} 的課程，已退還 " . number_format($credits_to_refund) . " 點。",
                    '/coach/schedule.php'
                );
                
                // 發送郵件通知學員
                if ($booking['email']) {
                    $subject = "【風行網球】您的課程預約已被取消";
                    $body = "親愛的 {$booking['student_name']} 您好，\n\n";
                    $body .= "很抱歉，您的以下課程預約已被教練取消：\n\n";
                    $body .= "📅 日期：" . date('Y/m/d', strtotime($booking['start_time'])) . " (" . $weekdays_n[date('w', strtotime($booking['start_time']))] . ")\n";
                    $body .= "⏰ 時間：{$time_str_n}\n";
                    $body .= "📍 地點：{$booking['venue_name']}\n\n";
                    if ($reason) {
                        $body .= "取消原因：$reason\n\n";
                    }
                    $body .= "已退還 " . number_format($credits_to_refund) . " 點至您的帳戶。\n如有任何問題，請與我們聯繫。\n\n風行網球團隊";
                    sendEmail($booking['email'], $subject, $body);
                }
                
                // 發送郵件通知教練自己
                $coach_email = $_SESSION['email'] ?? '';
                if ($coach_email) {
                    $subject = "【風行網球】課程取消確認";
                    $body = "親愛的 {$coach_name_n} 教練您好，\n\n";
                    $body .= "您已取消以下課程預約：\n\n";
                    $body .= "📅 日期：" . date('Y/m/d', strtotime($booking['start_time'])) . " (" . $weekdays_n[date('w', strtotime($booking['start_time']))] . ")\n";
                    $body .= "⏰ 時間：{$time_str_n}\n";
                    $body .= "👤 學員：{$booking['student_name']}\n";
                    $body .= "📍 地點：{$booking['venue_name']}\n\n";
                    if ($reason) {
                        $body .= "取消原因：$reason\n\n";
                    }
                    $body .= "已退還 " . number_format($credits_to_refund) . " 點給學員。該時段已重新開放。\n\n風行網球團隊";
                    sendEmail($coach_email, $subject, $body);
                }
            }
            $_SESSION['schedule_message'] = '已取消預約並通知學員（退還 ' . number_format($credits_to_refund) . ' 點）';
            header('Location: schedule.php');
            exit;
            } // end if ($b)
            } // end if reason not empty
        }
        
    } catch (Exception $e) {
        $_SESSION['schedule_error'] = '操作失敗: ' . $e->getMessage();
        header('Location: schedule.php');
        exit;
    }
}

// 讀取資料
$venues = $pdo->query("SELECT * FROM venues WHERE is_active = 1 ORDER BY region, name")->fetchAll();
$regions = $REGIONS;

// 取得未來排程
$stmt = $pdo->prepare("
    SELECT s.*, v.name as venue_name,
           (SELECT COUNT(*) FROM bookings b WHERE b.schedule_id = s.id AND b.status IN ('pending','reserved','confirmed')) as booking_count
    FROM schedules s 
    JOIN venues v ON s.venue_id = v.id 
    WHERE s.coach_id = ? AND s.start_time >= CURDATE()
    ORDER BY s.start_time ASC
");
$stmt->execute([$coach_id]);
$my_schedules = $stmt->fetchAll();

// 取得待處理預約 - 學員顯示姓名和暱稱
$stmt = $pdo->prepare("
    SELECT b.*, s.start_time, s.end_time, v.name as venue_name, 
           u.name as student_name, u.nickname as student_nickname, u.phone as student_phone, u.email as student_email
    FROM bookings b
    JOIN schedules s ON b.schedule_id = s.id
    JOIN venues v ON s.venue_id = v.id
    JOIN users u ON b.student_id = u.id
    WHERE s.coach_id = ? AND b.status = 'pending'
    ORDER BY s.start_time ASC
");
$stmt->execute([$coach_id]);
$pending_bookings = $stmt->fetchAll();

// 取得有排程的日期（用於複製功能）
$stmt = $pdo->prepare("SELECT DISTINCT DATE(start_time) as schedule_date FROM schedules WHERE coach_id = ? AND start_time >= CURDATE() AND status = 'open' ORDER BY schedule_date");
$stmt->execute([$coach_id]);
$available_dates = $stmt->fetchAll(PDO::FETCH_COLUMN);

// 取得已確認的課程（時程表）
$stmt = $pdo->prepare("
    SELECT b.*, s.start_time, s.end_time, s.duration_hours, v.name as venue_name, v.address as venue_address,
           u.name as student_name, u.nickname as student_nickname, u.phone as student_phone, u.email as student_email
    FROM bookings b
    JOIN schedules s ON b.schedule_id = s.id
    JOIN venues v ON s.venue_id = v.id
    JOIN users u ON b.student_id = u.id
    WHERE s.coach_id = ? AND b.status = 'confirmed' AND s.start_time >= CURDATE()
    ORDER BY s.start_time ASC
");
$stmt->execute([$coach_id]);
$confirmed_classes = $stmt->fetchAll();

require_once '../includes/header.php';
?>

<div class="container py-12" x-data="{ activeTab: 'classes', showCopyModal: false, rejectBookingId: null, showRejectModal: false }">
    <div class="flex items-center justify-between mb-8">
        <div class="flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-accent/20 flex items-center justify-center text-accent">
                <i class="fas fa-clock text-2xl"></i>
            </div>
            <div>
                <h1 class="text-3xl font-bold text-white">我的課表</h1>
                <p class="text-slate-400">設定可以上課的時間</p>
            </div>
        </div>
        <?php if (count($pending_bookings) > 0): ?>
        <div class="bg-amber-500/20 text-amber-400 px-4 py-2 rounded-xl font-bold animate-pulse">
            <i class="fas fa-bell mr-2"></i><?php echo count($pending_bookings); ?> 筆預約等你確認
        </div>
        <?php endif; ?>
    </div>

    <?php if ($message): ?>
    <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 5000)"
         x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 -translate-y-4" x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-200" x-transition:leave-start="opacity-100 translate-y-0" x-transition:leave-end="opacity-0 -translate-y-4"
         class="fixed top-24 left-1/2 -translate-x-1/2 z-[200] w-full max-w-lg">
        <div class="mx-4 p-5 rounded-2xl bg-emerald-600/95 backdrop-blur-lg border border-emerald-400/30 text-white shadow-2xl shadow-emerald-900/40 flex items-center gap-4">
            <div class="w-10 h-10 rounded-full bg-white/20 flex items-center justify-center flex-shrink-0">
                <i class="fas fa-check text-xl"></i>
            </div>
            <div class="flex-1 font-bold"><?php echo htmlspecialchars($message); ?></div>
            <button @click="show = false" class="text-white/60 hover:text-white transition-colors flex-shrink-0"><i class="fas fa-times"></i></button>
        </div>
    </div>
    <?php endif; ?>
    <?php if ($error): ?>
    <div x-data="{ show: true }" x-show="show"
         x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 -translate-y-4" x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-200" x-transition:leave-start="opacity-100 translate-y-0" x-transition:leave-end="opacity-0 -translate-y-4"
         class="fixed top-24 left-1/2 -translate-x-1/2 z-[200] w-full max-w-lg">
        <div class="mx-4 p-5 rounded-2xl bg-red-600/95 backdrop-blur-lg border border-red-400/30 text-white shadow-2xl shadow-red-900/40 flex items-center gap-4">
            <div class="w-10 h-10 rounded-full bg-white/20 flex items-center justify-center flex-shrink-0">
                <i class="fas fa-exclamation-triangle text-xl"></i>
            </div>
            <div class="flex-1 font-bold"><?php echo htmlspecialchars($error); ?></div>
            <button @click="show = false" class="text-white/60 hover:text-white transition-colors flex-shrink-0"><i class="fas fa-times"></i></button>
        </div>
    </div>
    <?php endif; ?>

    <!-- 分頁標籤 -->
    <div class="flex gap-2 mb-6 border-b border-white/10 pb-4 flex-wrap">
        <button @click="activeTab = 'classes'" :class="activeTab === 'classes' ? 'bg-accent text-white' : 'bg-slate-800 text-slate-400 hover:text-white'" class="px-5 py-2.5 rounded-xl font-bold transition-all relative">
            <i class="fas fa-chalkboard-teacher mr-2"></i>我的課程
            <?php if (count($confirmed_classes) > 0): ?>
            <span class="absolute -top-1 -right-1 w-5 h-5 bg-emerald-500 text-white text-xs rounded-full flex items-center justify-center"><?php echo count($confirmed_classes); ?></span>
            <?php endif; ?>
        </button>
        <button @click="activeTab = 'pending'" :class="activeTab === 'pending' ? 'bg-accent text-white' : 'bg-slate-800 text-slate-400 hover:text-white'" class="px-5 py-2.5 rounded-xl font-bold transition-all relative">
            <i class="fas fa-user-clock mr-2"></i>學員預約
            <?php if (count($pending_bookings) > 0): ?>
            <span class="absolute -top-1 -right-1 w-5 h-5 bg-red-500 text-white text-xs rounded-full flex items-center justify-center"><?php echo count($pending_bookings); ?></span>
            <?php endif; ?>
        </button>
        <button @click="activeTab = 'schedule'" :class="activeTab === 'schedule' ? 'bg-accent text-white' : 'bg-slate-800 text-slate-400 hover:text-white'" class="px-5 py-2.5 rounded-xl font-bold transition-all">
            <i class="fas fa-calendar-alt mr-2"></i>開放時段
        </button>
    </div>

    <!-- 我的課程分頁 -->
    <div x-show="activeTab === 'classes'">
        <?php if (count($confirmed_classes) > 0): ?>
        <div class="space-y-4">
            <?php 
            $current_date = '';
            foreach ($confirmed_classes as $cc): 
                $class_date = date('Y-m-d', strtotime($cc['start_time']));
                $student_display = $cc['student_nickname'] ?: $cc['student_name'];
                $student_real = ($cc['student_nickname'] && $cc['student_name'] && $cc['student_nickname'] !== $cc['student_name']) ? $cc['student_name'] : '';
                
                // 日期分隔
                if ($class_date != $current_date):
                    $current_date = $class_date;
            ?>
            <div class="flex items-center gap-3 mt-6 first:mt-0">
                <div class="w-10 h-10 rounded-xl bg-accent/20 flex items-center justify-center text-accent font-bold">
                    <?php echo date('d', strtotime($class_date)); ?>
                </div>
                <div>
                    <div class="text-white font-bold"><?php echo date('Y年m月d日', strtotime($class_date)); ?></div>
                    <div class="text-slate-500 text-sm"><?php echo ['日','一','二','三','四','五','六'][date('w', strtotime($class_date))]; ?>曜日</div>
                </div>
            </div>
            <?php endif; ?>
            
            <div class="glass-card flex flex-col md:flex-row md:items-center justify-between gap-4 border-l-4 border-emerald-500">
                <div class="flex items-center gap-4">
                    <div class="text-center">
                        <div class="text-2xl font-bold text-white"><?php echo date('H:i', strtotime($cc['start_time'])); ?></div>
                        <div class="text-xs text-slate-500">~<?php echo date('H:i', strtotime($cc['end_time'])); ?></div>
                    </div>
                    <div class="w-px h-12 bg-white/10"></div>
                    <div>
                        <div class="text-white font-bold text-lg"><?php echo htmlspecialchars($student_display); ?></div>
                        <?php if ($student_real): ?><div class="text-slate-500 text-xs"><?php echo htmlspecialchars($student_real); ?></div><?php endif; ?>
                        <div class="text-slate-400 text-sm flex items-center gap-3 flex-wrap">
                            <span><i class="fas fa-map-marker-alt text-accent mr-1"></i><?php echo htmlspecialchars($cc['venue_name']); ?></span>
                            <?php if ($cc['student_phone']): ?>
                            <a href="tel:<?php echo htmlspecialchars($cc['student_phone']); ?>" class="hover:text-accent"><i class="fas fa-phone mr-1"></i><?php echo htmlspecialchars($cc['student_phone']); ?></a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <span class="px-3 py-1 rounded-full text-xs font-bold bg-emerald-500/20 text-emerald-400 border border-emerald-500/20">已確認</span>
                    <button @click="rejectBookingId = <?php echo $cc['id']; ?>; showRejectModal = true" class="px-3 py-2 rounded-lg bg-red-500/10 hover:bg-red-500/20 text-red-400 text-sm font-bold transition-all" title="取消課程">
                        <i class="fas fa-times"></i>
                    </button>
                    <a href="class_exec.php?booking_id=<?php echo $cc['id']; ?>" class="px-4 py-2 rounded-lg bg-accent hover:bg-accent/80 text-white text-sm font-bold transition-all">
                        <i class="fas fa-play mr-1"></i>開始上課
                    </a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div class="glass-card text-center py-16">
            <i class="fas fa-calendar-check text-5xl text-slate-600 mb-4"></i>
            <div class="text-slate-400 text-lg mb-2">目前沒有已確認的課程</div>
            <div class="text-slate-500 text-sm">學員預約後，你同意就會出現在這裡</div>
        </div>
        <?php endif; ?>
    </div>

    <!-- 排程管理分頁 -->
    <div x-show="activeTab === 'schedule'" class="grid lg:grid-cols-3 gap-8">
        <div class="lg:col-span-1 space-y-6">
            <!-- 新增可用時段 -->
            <div class="glass-card">
                <h4 class="text-white font-bold mb-4 flex items-center gap-2">
                    <i class="fas fa-plus-circle text-accent"></i> 開放上課時間
                </h4>
                <form method="POST" class="space-y-4">
                    <input type="hidden" name="action" value="add_range">
                    <input type="hidden" name="slot_duration" value="0.5">
                    <div class="form-group">
                        <label class="text-sm text-slate-400">日期</label>
                        <input type="date" name="date" required min="<?php echo date('Y-m-d'); ?>" class="bg-slate-900">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="form-group">
                            <label class="text-sm text-slate-400">開始時間</label>
                            <select name="range_start" required class="bg-slate-900">
                                <?php for($h = 6; $h < 22; $h++): for($m = 0; $m < 60; $m += 30): $time = sprintf('%02d:%02d', $h, $m); ?>
                                    <option value="<?php echo $time; ?>" <?php echo $time == '09:00' ? 'selected' : ''; ?>><?php echo $time; ?></option>
                                <?php endfor; endfor; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="text-sm text-slate-400">結束時間</label>
                            <select name="range_end" required class="bg-slate-900">
                                <?php for($h = 6; $h < 23; $h++): for($m = 0; $m < 60; $m += 30): $time = sprintf('%02d:%02d', $h, $m); ?>
                                    <option value="<?php echo $time; ?>" <?php echo $time == '18:00' ? 'selected' : ''; ?>><?php echo $time; ?></option>
                                <?php endfor; endfor; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="text-sm text-slate-400">區域</label>
                        <select id="region_select" onchange="filterVenues()" class="bg-slate-900">
                            <option value="">請先選擇區域</option>
                            <?php foreach ($regions as $rk => $rv): ?>
                                <option value="<?php echo $rk; ?>"><?php echo $rv; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="text-sm text-slate-400">場地</label>
                        <select name="venue_id" id="venue_select" required class="bg-slate-900">
                            <option value="">請先選擇區域</option>
                        </select>
                    </div>
                    <script>
                    const venueData = <?php echo json_encode(array_map(function($v) { return ['id'=>$v['id'],'name'=>$v['name'],'region'=>$v['region']]; }, $venues)); ?>;
                    function filterVenues() {
                        const region = document.getElementById('region_select').value;
                        const sel = document.getElementById('venue_select');
                        sel.innerHTML = '<option value="">請選擇場地</option>';
                        venueData.filter(v => v.region === region).forEach(v => {
                            sel.innerHTML += '<option value="'+v.id+'">'+v.name+'</option>';
                        });
                    }
                    </script>
                    <div class="text-xs text-slate-500 bg-slate-900/50 rounded-lg p-3">
                        <i class="fas fa-info-circle text-accent mr-1"></i>
                        時段會以 <span class="text-accent font-bold">30分鐘</span> 為單位，學員可以選擇要上多久。
                    </div>
                    <button type="submit" class="btn btn-primary w-full">新增時段</button>
                </form>
            </div>
            
            <!-- 複製時段 -->
            <?php if (count($available_dates) > 0): ?>
            <div class="glass-card" x-data="{ 
                mode: 'single',
                singleDate: '',
                rangeStart: '',
                rangeEnd: ''
            }">
                <h4 class="text-white font-bold mb-4 flex items-center gap-2">
                    <i class="fas fa-copy text-accent"></i> 複製到其他天
                </h4>
                <form method="POST" class="space-y-4">
                    <input type="hidden" name="action" value="copy_day">
                    <div class="form-group">
                        <label class="text-sm text-slate-400">從哪天複製</label>
                        <select name="source_date" required class="bg-slate-900">
                            <?php foreach ($available_dates as $d): ?>
                                <option value="<?php echo $d; ?>"><?php echo date('Y/m/d', strtotime($d)); ?> (<?php echo ['日','一','二','三','四','五','六'][date('w', strtotime($d))]; ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="flex gap-2 mb-2">
                        <button type="button" @click="mode = 'single'" :class="mode === 'single' ? 'bg-accent text-white' : 'bg-slate-700 text-slate-300'" class="flex-1 py-2 rounded-lg text-sm font-bold transition-all">選單天</button>
                        <button type="button" @click="mode = 'range'" :class="mode === 'range' ? 'bg-accent text-white' : 'bg-slate-700 text-slate-300'" class="flex-1 py-2 rounded-lg text-sm font-bold transition-all">選範圍</button>
                    </div>
                    
                    <!-- 單天選擇 -->
                    <div x-show="mode === 'single'" class="form-group">
                        <label class="text-sm text-slate-400">複製到哪天</label>
                        <input type="date" name="single_target" x-model="singleDate" min="<?php echo date('Y-m-d', strtotime('+1 day')); ?>" class="bg-slate-900">
                    </div>
                    
                    <!-- 範圍選擇 -->
                    <div x-show="mode === 'range'" class="space-y-3">
                        <div class="grid grid-cols-2 gap-3">
                            <div class="form-group">
                                <label class="text-sm text-slate-400">從</label>
                                <input type="date" name="range_start" x-model="rangeStart" min="<?php echo date('Y-m-d', strtotime('+1 day')); ?>" class="bg-slate-900">
                            </div>
                            <div class="form-group">
                                <label class="text-sm text-slate-400">到</label>
                                <input type="date" name="range_end" x-model="rangeEnd" :min="rangeStart || '<?php echo date('Y-m-d', strtotime('+1 day')); ?>'" class="bg-slate-900">
                            </div>
                        </div>
                        <div class="text-xs text-slate-500 bg-slate-900/50 rounded-lg p-2">
                            <template x-if="rangeStart && rangeEnd">
                                <span>會複製到 <span class="text-accent" x-text="Math.max(0, Math.ceil((new Date(rangeEnd) - new Date(rangeStart)) / (1000*60*60*24)) + 1)"></span> 天</span>
                            </template>
                        </div>
                    </div>
                    
                    <input type="hidden" name="copy_mode" :value="mode">
                    <button type="submit" class="btn btn-secondary w-full">確定複製</button>
                </form>
            </div>
            <?php endif; ?>
        </div>

        <div class="lg:col-span-2">
            <div class="glass-card p-0 overflow-hidden">
                <div class="p-4 border-b border-white/5 flex justify-between items-center bg-slate-800/50">
                    <h3 class="text-lg font-bold text-white">已開放的時段</h3>
                    <span class="text-xs bg-slate-700 text-white px-2 py-1 rounded"><?php echo count($my_schedules); ?> 筆</span>
                </div>
                
                <div class="divide-y divide-white/5 max-h-[600px] overflow-y-auto">
                    <?php foreach ($my_schedules as $s): ?>
                    <div class="p-4 flex items-center justify-between hover:bg-white/5 transition-colors group">
                        <div class="flex items-center gap-4">
                            <div class="flex flex-col items-center justify-center w-12 h-12 bg-slate-800 rounded-xl border border-white/5">
                                <span class="text-[10px] text-slate-400 font-bold"><?php echo date('n', strtotime($s['start_time'])); ?>月</span>
                                <span class="text-lg text-white font-black"><?php echo date('d', strtotime($s['start_time'])); ?></span>
                            </div>
                            <div>
                                <div class="text-white font-bold">
                                    <?php echo date('H:i', strtotime($s['start_time'])); ?> - <?php echo date('H:i', strtotime($s['end_time'])); ?>
                                    <span class="text-slate-500 text-sm ml-2">(<?php echo ['日','一','二','三','四','五','六'][date('w', strtotime($s['start_time']))]; ?>)</span>
                                </div>
                                <div class="text-slate-400 text-sm flex items-center gap-2">
                                    <i class="fas fa-map-marker-alt text-accent text-xs"></i>
                                    <?php echo htmlspecialchars($s['venue_name']); ?>
                                </div>
                            </div>
                        </div>
                        
                        <div class="flex items-center gap-3">
                            <?php 
                            $status = $s['status'];
                            $badges = [
                                'open' => ['bg-green-500/10 border-green-500/20', 'text-green-400', '可預約'],
                                'booked' => ['bg-amber-500/10 border-amber-500/20', 'text-amber-400', '有人預約'],
                                'completed' => ['bg-blue-500/10 border-blue-500/20', 'text-blue-400', '已上完'],
                                'cancelled' => ['bg-slate-500/10 border-slate-500/20', 'text-slate-400', '取消了'],
                            ];
                            $b = $badges[$status] ?? ['bg-slate-500/10', 'text-slate-400', $status];
                            ?>
                            <?php if ($s['booking_count'] > 0): ?>
                            <span class="text-xs text-amber-400"><i class="fas fa-user"></i> <?php echo $s['booking_count']; ?></span>
                            <?php endif; ?>
                            <span class="px-3 py-1 rounded-full text-xs font-bold border <?php echo $b[0] . ' ' . $b[1]; ?>">
                                <?php echo $b[2]; ?>
                            </span>
                            <?php if ($status == 'open'): ?>
                            <form method="POST" class="inline" onsubmit="return confirm('確定刪除此時段？');">
                                <input type="hidden" name="action" value="delete_schedule">
                                <input type="hidden" name="schedule_id" value="<?php echo $s['id']; ?>">
                                <button class="w-8 h-8 rounded-lg bg-slate-800 text-slate-500 hover:bg-red-500/20 hover:text-red-400 transition-colors opacity-0 group-hover:opacity-100">
                                    <i class="fas fa-trash-alt text-xs"></i>
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    
                    <?php if(count($my_schedules)==0): ?>
                        <div class="p-12 text-center text-slate-500">
                            <i class="fas fa-calendar-times text-4xl mb-4 block opacity-50"></i>
                            還沒有開放時段，從左邊新增吧！
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- 待確認預約分頁 -->
    <div x-show="activeTab === 'pending'">
        <?php if (count($pending_bookings) > 0): ?>
        <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-4">
            <?php foreach ($pending_bookings as $pb): ?>
            <?php 
                $student_display = $pb['student_nickname'] ?: $pb['student_name'];
                $student_real = ($pb['student_nickname'] && $pb['student_name'] && $pb['student_nickname'] !== $pb['student_name']) ? $pb['student_name'] : '';
            ?>
            <div class="glass-card border-l-4 border-amber-500">
                <div class="flex items-start justify-between mb-4">
                    <div>
                        <div class="text-white font-bold text-lg"><?php echo htmlspecialchars($student_display); ?></div>
                        <?php if ($student_real): ?><div class="text-slate-500 text-xs"><?php echo htmlspecialchars($student_real); ?></div><?php endif; ?>
                        <div class="text-slate-500 text-xs mt-1">
                            <i class="fas fa-lock mr-1"></i>確認後可查看學員聯絡方式
                        </div>
                    </div>
                    <span class="px-2 py-1 rounded-lg bg-amber-500/20 text-amber-400 text-xs font-bold">等你確認</span>
                </div>
                
                <div class="space-y-2 text-sm mb-4">
                    <div class="flex items-center gap-2 text-slate-300">
                        <i class="fas fa-calendar text-accent w-4"></i>
                        <?php echo date('Y/m/d', strtotime($pb['start_time'])); ?> (<?php echo ['日','一','二','三','四','五','六'][date('w', strtotime($pb['start_time']))]; ?>)
                    </div>
                    <div class="flex items-center gap-2 text-slate-300">
                        <i class="fas fa-clock text-accent w-4"></i>
                        <?php echo date('H:i', strtotime($pb['start_time'])); ?> - <?php echo date('H:i', strtotime($pb['end_time'])); ?>
                    </div>
                    <div class="flex items-center gap-2 text-slate-300">
                        <i class="fas fa-map-marker-alt text-accent w-4"></i>
                        <?php echo htmlspecialchars($pb['venue_name']); ?>
                    </div>
                </div>
                
                <div class="flex gap-2">
                    <form method="POST" class="flex-1">
                        <input type="hidden" name="action" value="confirm_booking">
                        <input type="hidden" name="booking_id" value="<?php echo $pb['id']; ?>">
                        <button type="submit" class="w-full py-2 rounded-lg bg-emerald-500 hover:bg-emerald-600 text-white font-bold text-sm transition-all">
                            <i class="fas fa-check mr-1"></i>同意
                        </button>
                    </form>
                    <button @click="rejectBookingId = <?php echo $pb['id']; ?>; showRejectModal = true" class="flex-1 py-2 rounded-lg bg-red-500/20 hover:bg-red-500/30 text-red-400 font-bold text-sm transition-all">
                        <i class="fas fa-times mr-1"></i>取消
                    </button>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div class="glass-card text-center py-12">
            <i class="fas fa-inbox text-5xl text-slate-600 mb-4"></i>
            <div class="text-slate-400">目前沒有學員預約</div>
        </div>
        <?php endif; ?>
    </div>

    <!-- 拒絕預約彈窗 -->
    <div x-show="showRejectModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-black/70" @click="showRejectModal = false"></div>
        <div class="relative bg-slate-800 rounded-2xl p-6 w-full max-w-md border border-white/10">
            <h3 class="text-xl font-bold text-white mb-4"><i class="fas fa-times-circle text-red-400 mr-2"></i>取消這筆預約</h3>
            <form method="POST" x-data="{ reason: '' }">
                <input type="hidden" name="action" value="reject_booking">
                <input type="hidden" name="booking_id" x-bind:value="rejectBookingId">
                <div class="mb-4">
                    <label class="block text-sm text-slate-400 mb-2">取消原因 <span class="text-red-400">*必填</span></label>
                    <textarea name="cancel_reason" rows="3" x-model="reason" required class="w-full bg-slate-900 border border-white/10 rounded-xl px-4 py-3 text-white" placeholder="請說明取消原因..."></textarea>
                    <p x-show="reason.trim() === ''" class="text-red-400 text-xs mt-1"><i class="fas fa-exclamation-circle mr-1"></i>請填寫取消原因</p>
                </div>
                <div class="flex gap-3">
                    <button type="button" @click="showRejectModal = false" class="flex-1 py-3 rounded-xl bg-slate-700 text-slate-300 font-bold">算了</button>
                    <button type="submit" :disabled="reason.trim() === ''" :class="reason.trim() === '' ? 'opacity-50 cursor-not-allowed' : ''" class="flex-1 py-3 rounded-xl bg-red-500 text-white font-bold">確定取消</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
