<?php
require_once '../config.php';
requireRole('student');

$student_id = $_SESSION['user_id'];

// POST-redirect-GET: 顯示上次操作結果
$message = $_SESSION['booking_message'] ?? '';
$error = $_SESSION['booking_error'] ?? '';
unset($_SESSION['booking_message'], $_SESSION['booking_error']);

// 取得學員當前點數
$stmt = $pdo->prepare("SELECT credits FROM users WHERE id = ?");
$stmt->execute([$student_id]);
$user = $stmt->fetch();
$current_credits = $user['credits'];

// 處理 POST 請求
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? 'book';
    
    // 預約課程（新版：點擊方塊選擇時段）
    if ($action == 'book' && isset($_POST['coach_id']) && isset($_POST['selected_slots'])) {
        $coach_id = intval($_POST['coach_id']);
        $venue_id = intval($_POST['venue_id']);
        $book_date = $_POST['book_date'];
        $selected_slots = json_decode($_POST['selected_slots'], true) ?: [];
        
        // 取得教練時薪（點數 1:1 金額）
        $rate_stmt = $pdo->prepare("SELECT COALESCE(cp.base_hourly_rate, 1500) FROM coach_profiles cp JOIN users u ON cp.user_id = u.id WHERE u.id = ? AND u.role = 'coach'");
        $rate_stmt->execute([$coach_id]);
        $coach_hourly_rate = (float)$rate_stmt->fetchColumn();
        
        // 驗證時段連貫性
        $slots_consecutive = true;
        if (count($selected_slots) > 1) {
            sort($selected_slots);
            for ($i = 1; $i < count($selected_slots); $i++) {
                $prev_mins = intval(substr($selected_slots[$i-1], 0, 2)) * 60 + intval(substr($selected_slots[$i-1], 3, 2));
                $curr_mins = intval(substr($selected_slots[$i], 0, 2)) * 60 + intval(substr($selected_slots[$i], 3, 2));
                if ($curr_mins - $prev_mins !== 30) { $slots_consecutive = false; break; }
            }
        }
        
        if (empty($selected_slots)) {
            $error = '請選擇至少一個時段。';
        } elseif (!$slots_consecutive) {
            $error = '請選擇連續的時段。';
        } else {
            // 預先計算總費用（教練費 + 場地費 + 燈光費）
            $duration = count($selected_slots) * 0.5;
            $start_time_temp = $selected_slots[0];
            $start_datetime_temp = "$book_date $start_time_temp:00";
            $venue_cost_temp = calculateVenueFee($venue_id, $start_datetime_temp, $duration);
            $coach_fee = $duration * $coach_hourly_rate;
            $total_cost = $coach_fee + $venue_cost_temp['total'];
            
            if ($current_credits < $total_cost) {
                $error = '點數不足（需要 ' . number_format($total_cost) . ' 點，目前剩餘 ' . number_format($current_credits) . ' 點），請先購買課程。';
        } else {
            try {
                $pdo->beginTransaction();
                
                // 排序選擇的時段
                sort($selected_slots);
                
                // 安全檢查：確保有選擇時段
                if (empty($selected_slots)) {
                    throw new Exception('未選擇任何時段');
                }
                
                $start_time = $selected_slots[0];
                $last_slot = $selected_slots[count($selected_slots) - 1];
                
                // 計算開始和結束時間
                $start_datetime = "$book_date $start_time:00";
                // 結束時間 = 最後一個時段 + 30分鐘
                $end_datetime = date('Y-m-d H:i:s', strtotime("$book_date $last_slot:00") + 1800);
                $duration = count($selected_slots) * 0.5; // 每個時段30分鐘
                
                // 計算場地費用（根據尖峰/離峰時段）
                $venue_cost = calculateVenueFee($venue_id, $start_datetime, $duration);
                $venue_fee = $venue_cost['venue_fee'];
                $light_fee = $venue_cost['light_fee'];
                $venue_total = $venue_cost['total'];
                
                // 找出需要預約的時段
                $slots_needed = count($selected_slots);
                $time_conditions = [];
                $params = [$coach_id, $venue_id];
                foreach ($selected_slots as $slot) {
                    $time_conditions[] = "start_time = ?";
                    $params[] = "$book_date $slot:00";
                }
                
                $stmt = $pdo->prepare("
                    SELECT id FROM schedules 
                    WHERE coach_id = ? AND venue_id = ? AND status = 'open'
                    AND (" . implode(' OR ', $time_conditions) . ")
                    ORDER BY start_time ASC
                ");
                $stmt->execute($params);
                $available_slots = $stmt->fetchAll(PDO::FETCH_COLUMN);
                
                if (count($available_slots) < $slots_needed) {
                    $pdo->rollBack();
                    $error = '選擇的時段已被預約或不可用，請重新選擇。';
                } else {
                    // 建立一個新的 schedule 記錄來代表這個預約
                    $pdo->prepare("
                        INSERT INTO schedules (coach_id, venue_id, start_time, end_time, duration_hours, status)
                        VALUES (?, ?, ?, ?, ?, 'booked')
                    ")->execute([$coach_id, $venue_id, $start_datetime, $end_datetime, $duration]);
                    $new_schedule_id = $pdo->lastInsertId();
                    
                    // 將原本的30分鐘時段標記為已預約
                    $placeholders = implode(',', array_fill(0, count($available_slots), '?'));
                    $pdo->prepare("UPDATE schedules SET status = 'booked' WHERE id IN ($placeholders)")->execute($available_slots);
                    
                    // 扣除點數（教練費 + 場地費 + 燈光費）
                    $coach_fee = $duration * $coach_hourly_rate;
                    $credits_to_deduct = round($coach_fee + $venue_total, 2);
                    
                    // 建立預約記錄（含扣除點數，退款時使用此值）
                    $pdo->prepare("INSERT INTO bookings (schedule_id, student_id, credits_deducted, status) VALUES (?, ?, ?, 'pending')")
                        ->execute([$new_schedule_id, $student_id, $credits_to_deduct]);
                    
                    $pdo->prepare("UPDATE users SET credits = credits - ? WHERE id = ?")->execute([$credits_to_deduct, $student_id]);
                    
                    $pdo->commit();
                    $peak_sur = $venue_cost['peak_surcharge'] ?? 0;
                    $msg_parts = ['教練 $' . number_format($coach_fee), '場地 $' . number_format($venue_fee), '燈光 $' . number_format($light_fee)];
                    if ($peak_sur > 0) $msg_parts[] = '尖峰使用費 $' . number_format($peak_sur);
                    $message = '預約申請已送出！已扣除 ' . number_format($credits_to_deduct) . ' 點（' . implode(' + ', $msg_parts) . '），請等待教練確認。';
                    $current_credits -= $credits_to_deduct;
                }
            } catch(Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = '系統錯誤: ' . $e->getMessage();
            }
        }
    }
    }
    
    // 取消預約
    elseif ($action == 'cancel' && isset($_POST['booking_id'])) {
        $booking_id = intval($_POST['booking_id']);
        $reason = trim($_POST['cancel_reason'] ?? '');
        
        if ($reason === '') {
            $error = '請填寫取消原因。';
        } else try {
            // 檢查是否為本人的預約，且狀態可取消
            $stmt = $pdo->prepare("
                SELECT b.*, b.credits_deducted, s.start_time, s.end_time, s.coach_id, s.venue_id, 
                       u.email as coach_email, u.name as coach_name,
                       COALESCE(cp.base_hourly_rate, 1500) as coach_hourly_rate
                FROM bookings b
                JOIN schedules s ON b.schedule_id = s.id
                JOIN users u ON s.coach_id = u.id
                LEFT JOIN coach_profiles cp ON u.id = cp.user_id
                WHERE b.id = ? AND b.student_id = ? AND b.status IN ('pending', 'reserved', 'confirmed')
            ");
            $stmt->execute([$booking_id, $student_id]);
            $booking = $stmt->fetch();
            
            if (!$booking) {
                $error = '找不到此預約或無法取消';
            } else {
                // 未確認的預約可以隨時取消，已確認的需要在24小時前
                $class_time = strtotime($booking['start_time']);
                $now = time();
                $hours_before = ($class_time - $now) / 3600;
                $is_pending = ($booking['status'] == 'pending');
                
                if (!$is_pending && $hours_before < 24) {
                    $error = '已確認的課程在上課前24小時內無法取消，請聯繫客服。';
                } else {
                    $pdo->beginTransaction();
                    
                    // 更新預約狀態（WHERE 條件限制 status 防止併發重複退款）
                    $cancel_stmt = $pdo->prepare("UPDATE bookings SET status = 'cancelled', cancel_reason = ?, cancelled_by = 'student', cancelled_by_user_id = ?, cancelled_at = NOW() WHERE id = ? AND status IN ('pending','reserved','confirmed')");
                    $cancel_stmt->execute([$reason, $student_id, $booking_id]);
                    
                    // 確認狀態確實被更新（rowCount=0 表示已被其他操作改變）
                    if ($cancel_stmt->rowCount() === 0) {
                        $pdo->rollBack();
                        $error = '取消失敗，預約狀態已變更。';
                    } else {
                    
                    // 釋放合併的時段記錄
                    $pdo->prepare("UPDATE schedules SET status = 'open' WHERE id = ?")->execute([$booking['schedule_id']]);
                    
                    // 釋放原始 30 分鐘時段（將被標記為 booked 的原始小時段還原為 open）
                    $pdo->prepare("
                        UPDATE schedules SET status = 'open' 
                        WHERE coach_id = ? AND venue_id = ? AND status = 'booked'
                        AND start_time >= ? AND end_time <= ?
                        AND id != ?
                    ")->execute([
                        $booking['coach_id'], $booking['venue_id'],
                        $booking['start_time'], $booking['end_time'],
                        $booking['schedule_id']
                    ]);
                    
                    // 退還點數：優先使用記錄的扣除金額，無記錄時才重新計算
                    if (!empty($booking['credits_deducted']) && $booking['credits_deducted'] > 0) {
                        $credits_to_refund = (float)$booking['credits_deducted'];
                    } else {
                        $refund_start = strtotime($booking['start_time']);
                        $refund_end = strtotime($booking['end_time']);
                        $slot_count = max(1, ($refund_end - $refund_start) / 1800);
                        $duration_hours = $slot_count * 0.5;
                        $venue_cost = calculateVenueFee($booking['venue_id'], $booking['start_time'], $duration_hours);
                        $coach_fee_refund = $duration_hours * $booking['coach_hourly_rate'];
                        $credits_to_refund = round($coach_fee_refund + $venue_cost['total'], 2);
                    }
                    
                    $pdo->prepare("UPDATE users SET credits = credits + ? WHERE id = ?")->execute([$credits_to_refund, $student_id]);
                    
                    $pdo->commit();
                    $current_credits += $credits_to_refund;
                    
                    // 通知資訊
                    $student_name = $_SESSION['name'] ?? '學員';
                    $weekdays = ['日','一','二','三','四','五','六'];
                    $date_str = date('m/d', strtotime($booking['start_time'])) . '(' . $weekdays[date('w', strtotime($booking['start_time']))] . ')';
                    $time_str = date('H:i', strtotime($booking['start_time'])) . '-' . date('H:i', strtotime($booking['end_time']));
                    
                    // 系統通知：通知教練
                    $coach_id_notify = $booking['coach_id'];
                    sendNotification(
                        $coach_id_notify,
                        'booking_cancelled',
                        '學員取消課程',
                        "學員 {$student_name} 取消了 {$date_str} {$time_str} 的課程" . ($reason ? "，原因：{$reason}" : '') . "。該時段已重新開放。",
                        '/coach/schedule.php'
                    );
                    
                    // 系統通知：通知學員自己（確認紀錄）
                    sendNotification(
                        $student_id,
                        'booking_cancelled',
                        '課程已取消',
                        "您已取消 {$date_str} {$time_str} 與 {$booking['coach_name']} 教練的課程，已退還 " . number_format($credits_to_refund) . " 點。",
                        '/student/booking.php'
                    );
                    
                    // 發送郵件通知教練
                    if ($booking['coach_email']) {
                        $subject = "【風行網球】學員取消課程通知";
                        $body = "親愛的 {$booking['coach_name']} 教練您好，\n\n";
                        $body .= "學員 $student_name 已取消以下課程預約：\n\n";
                        $body .= "📅 日期：" . date('Y/m/d', strtotime($booking['start_time'])) . " (" . $weekdays[date('w', strtotime($booking['start_time']))] . ")\n";
                        $body .= "⏰ 時間：{$time_str}\n\n";
                        if ($reason) {
                            $body .= "取消原因：$reason\n\n";
                        }
                        $body .= "該時段已重新開放預約。\n\n風行網球團隊";
                        sendEmail($booking['coach_email'], $subject, $body);
                    }
                    
                    // 發送郵件通知學員
                    $student_email = $_SESSION['email'] ?? '';
                    if ($student_email) {
                        $subject = "【風行網球】課程取消確認";
                        $body = "親愛的 {$student_name} 您好，\n\n";
                        $body .= "您已成功取消以下課程預約：\n\n";
                        $body .= "📅 日期：" . date('Y/m/d', strtotime($booking['start_time'])) . " (" . $weekdays[date('w', strtotime($booking['start_time']))] . ")\n";
                        $body .= "⏰ 時間：{$time_str}\n";
                        $body .= "👤 教練：{$booking['coach_name']}\n\n";
                        $body .= "已退還 " . number_format($credits_to_refund) . " 點至您的帳戶。\n\n風行網球團隊";
                        sendEmail($student_email, $subject, $body);
                    }
                    
                    $message = '預約已取消，點數已退還。';
                }
            }
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = '取消失敗: ' . $e->getMessage();
        }
    }
    
    // POST-redirect-GET: 儲存訊息到 session 並重導
    if ($message || $error) {
        if ($message) $_SESSION['booking_message'] = $message;
        if ($error) $_SESSION['booking_error'] = $error;
        header('Location: booking.php');
        exit;
    }
}

require_once '../includes/header.php';

// 篩選參數
$filter_coach = isset($_GET['coach']) ? intval($_GET['coach']) : 0;
$filter_date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$filter_date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$filter_region = isset($_GET['region']) ? $_GET['region'] : '';
$filter_venue = isset($_GET['venue']) ? intval($_GET['venue']) : 0;

// 日期範圍驗證：結束日期不能早於開始日期
$date_range_error = '';
if ($filter_date_from && $filter_date_to && $filter_date_from > $filter_date_to) {
    $date_range_error = '結束日期不能早於開始日期，已自動修正。';
    $filter_date_to = $filter_date_from;
}

// 建立查詢 - 取得教練每天的可用時段範圍（合併顯示）
$sql = "
    SELECT s.coach_id, DATE(s.start_time) as class_date, s.venue_id,
           MIN(s.start_time) as day_start, MAX(s.end_time) as day_end,
           GROUP_CONCAT(s.id ORDER BY s.start_time) as slot_ids,
           GROUP_CONCAT(TIME_FORMAT(s.start_time, '%H:%i') ORDER BY s.start_time) as open_times,
           u.nickname as coach_nickname, u.name as coach_name, u.avatar, u.email as coach_email, u.phone as coach_phone,
           cp.specialty, cp.bio, cp.coach_level, cp.years_experience, cp.certifications, cp.certification_images,
           v.name as venue_name, v.region, v.address,
           COALESCE(cp.base_hourly_rate, 1500) as display_price
    FROM schedules s
    JOIN users u ON s.coach_id = u.id
    LEFT JOIN coach_profiles cp ON u.id = cp.user_id
    JOIN venues v ON s.venue_id = v.id
    WHERE s.status = 'open' AND s.start_time > NOW()
";
$params = [];

if ($filter_region) { 
    $sql .= " AND v.region = ?"; 
    $params[] = $filter_region; 
}
if ($filter_venue) { 
    $sql .= " AND s.venue_id = ?"; 
    $params[] = $filter_venue; 
}
if ($filter_coach) { 
    $sql .= " AND s.coach_id = ?"; 
    $params[] = $filter_coach; 
}
if ($filter_date_from) { 
    $sql .= " AND DATE(s.start_time) >= ?"; 
    $params[] = $filter_date_from; 
}
if ($filter_date_to) { 
    $sql .= " AND DATE(s.start_time) <= ?"; 
    $params[] = $filter_date_to; 
}

$sql .= " GROUP BY s.coach_id, DATE(s.start_time), s.venue_id ORDER BY class_date ASC, day_start ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$available_slots = $stmt->fetchAll();

// 取得教練列表
$coaches = $pdo->query("SELECT id, name, nickname FROM users WHERE role = 'coach' AND is_active = 1")->fetchAll();

// 取得場地列表
$venues = $pdo->query("SELECT id, name, region FROM venues WHERE is_active = 1 ORDER BY region, name")->fetchAll();

// 取得學員的預約
$stmt = $pdo->prepare("
    SELECT b.*, s.start_time, s.end_time, s.duration_hours, 
           u.nickname as coach_nickname, u.name as coach_name, u.phone as coach_phone, u.email as coach_email,
           v.name as venue_name,
           TIMESTAMPDIFF(HOUR, NOW(), s.start_time) as hours_until
    FROM bookings b
    JOIN schedules s ON b.schedule_id = s.id
    JOIN users u ON s.coach_id = u.id
    JOIN venues v ON s.venue_id = v.id
    WHERE b.student_id = ? AND b.status IN ('pending', 'reserved', 'confirmed') AND s.start_time > NOW()
    ORDER BY s.start_time ASC
");
$stmt->execute([$student_id]);
$my_bookings = $stmt->fetchAll();

$regions = $REGIONS;
?>

<div class="container py-12">
    <div class="flex flex-col md:flex-row justify-between items-end mb-8 gap-4">
        <div>
            <h1 class="text-3xl font-bold text-white">預約課程</h1>
            <p class="text-slate-400 mt-2">選擇教練和時間，預約你的課程</p>
        </div>
        
        <div class="bg-gradient-to-r from-slate-800 to-slate-900 px-6 py-3 rounded-xl border border-white/10 flex items-center gap-3 shadow-lg">
            <span class="text-slate-400 text-sm">你的點數</span>
            <span class="text-3xl font-bold text-accent"><?php echo $current_credits; ?></span>
            <span class="text-slate-500 text-xs self-end mb-1">點</span>
        </div>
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
    <?php if ($date_range_error): ?>
        <div class="mb-6 p-4 rounded-xl bg-amber-500/10 border border-amber-500/20 text-amber-400 flex items-center gap-3">
            <i class="fas fa-exclamation-circle text-xl"></i> <?php echo htmlspecialchars($date_range_error); ?>
        </div>
    <?php endif; ?>

    <!-- 我的預約 -->
    <?php if (count($my_bookings) > 0): ?>
    <div class="glass-card mb-8 p-0 overflow-hidden">
        <div class="p-4 bg-accent/10 border-b border-white/10 flex items-center justify-between">
            <h3 class="text-white font-bold flex items-center gap-2">
                <i class="fas fa-calendar-check text-accent"></i> 我的預約
            </h3>
            <span class="text-xs bg-accent/20 text-accent px-2 py-1 rounded"><?php echo count($my_bookings); ?> 筆</span>
        </div>
        <div class="px-4 py-2 bg-blue-500/5 border-b border-white/5 text-xs text-blue-400 flex items-center gap-2">
            <i class="fas fa-info-circle"></i>同一天有空檔仍可繼續加選課程，往下瀏覽可用時段即可預約。
        </div>
        <div class="divide-y divide-white/5">
            <?php foreach ($my_bookings as $mb): ?>
            <div class="p-4 flex flex-col md:flex-row md:items-center justify-between gap-4 hover:bg-white/5 transition-colors">
                <div class="flex items-center gap-4">
                    <div class="flex flex-col items-center justify-center w-14 h-14 bg-slate-800 rounded-xl border border-white/5">
                        <span class="text-xs text-slate-400 font-bold"><?php echo date('n', strtotime($mb['start_time'])); ?>月</span>
                        <span class="text-xl text-white font-black"><?php echo date('d', strtotime($mb['start_time'])); ?></span>
                    </div>
                    <div>
                        <div class="text-white font-bold">
                            <?php echo date('H:i', strtotime($mb['start_time'])); ?> - <?php echo date('H:i', strtotime($mb['end_time'])); ?>
                            <span class="text-slate-500 text-sm ml-2">(<?php echo ['日','一','二','三','四','五','六'][date('w', strtotime($mb['start_time']))]; ?>)</span>
                        </div>
                        <div class="text-slate-400 text-sm">
                            <i class="fas fa-user text-accent mr-1"></i><?php echo htmlspecialchars($mb['coach_nickname'] ?: $mb['coach_name']); ?><?php if ($mb['coach_nickname'] && $mb['coach_name'] && $mb['coach_nickname'] !== $mb['coach_name']): ?> <span class="text-slate-500">(<?php echo htmlspecialchars($mb['coach_name']); ?>)</span><?php endif; ?>
                            <span class="mx-2">·</span>
                            <i class="fas fa-map-marker-alt text-accent mr-1"></i><?php echo htmlspecialchars($mb['venue_name']); ?>
                        </div>
                        <?php if ($mb['status'] == 'confirmed'): ?>
                        <div class="text-slate-400 text-xs mt-1 flex items-center gap-3 flex-wrap">
                            <?php if ($mb['coach_phone']): ?>
                            <a href="tel:<?php echo htmlspecialchars($mb['coach_phone']); ?>" class="hover:text-accent transition-colors"><i class="fas fa-phone text-accent mr-1"></i><?php echo htmlspecialchars($mb['coach_phone']); ?></a>
                            <?php endif; ?>
                            <?php if ($mb['coach_email']): ?>
                            <a href="mailto:<?php echo htmlspecialchars($mb['coach_email']); ?>" class="hover:text-accent transition-colors"><i class="fas fa-envelope text-accent mr-1"></i><?php echo htmlspecialchars($mb['coach_email']); ?></a>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <?php if ($mb['status'] == 'pending'): ?>
                    <span class="px-3 py-1 rounded-full text-xs font-bold bg-amber-500/20 text-amber-400 border border-amber-500/20">等教練確認</span>
                    <!-- 未確認的預約可以隨時取消 -->
                    <button @click="$dispatch('open-cancel-modal', { id: <?php echo $mb['id']; ?> })" 
                            class="px-3 py-1.5 rounded-lg bg-red-500/10 text-red-400 text-sm font-bold hover:bg-red-500/20 transition-all">
                        <i class="fas fa-times mr-1"></i>取消
                    </button>
                    <?php else: ?>
                    <span class="px-3 py-1 rounded-full text-xs font-bold bg-emerald-500/20 text-emerald-400 border border-emerald-500/20">教練已同意</span>
                    <!-- 已確認的預約需要24小時前才能取消 -->
                    <?php if ($mb['hours_until'] >= 24): ?>
                    <button @click="$dispatch('open-cancel-modal', { id: <?php echo $mb['id']; ?> })" 
                            class="px-3 py-1.5 rounded-lg bg-red-500/10 text-red-400 text-sm font-bold hover:bg-red-500/20 transition-all">
                        <i class="fas fa-times mr-1"></i>取消
                    </button>
                    <?php else: ?>
                    <span class="text-xs text-slate-500">24小時內不能取消</span>
                    <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        
    </div>
    <?php endif; ?>

    <!-- 取消預約彈窗（移到外層，確保正確置中） -->
    <div x-data="{ cancelId: null, showCancelModal: false, cancelReason: '' }" 
         @open-cancel-modal.window="cancelId = $event.detail.id; cancelReason = ''; showCancelModal = true">
        <div x-show="showCancelModal" x-cloak 
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             class="fixed inset-0 z-[100] flex items-center justify-center p-4" 
             @keydown.escape.window="showCancelModal = false">
            <div class="absolute inset-0 bg-black/80 backdrop-blur-sm" @click="showCancelModal = false"></div>
            <div x-show="showCancelModal"
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0 scale-95"
                 x-transition:enter-end="opacity-100 scale-100"
                 x-transition:leave="transition ease-in duration-150"
                 x-transition:leave-start="opacity-100 scale-100"
                 x-transition:leave-end="opacity-0 scale-95"
                 class="relative bg-slate-900 rounded-2xl w-full max-w-md border border-white/10 shadow-2xl overflow-hidden">
                <div class="p-6 bg-red-500/10 border-b border-white/10">
                    <h3 class="text-xl font-bold text-white flex items-center gap-3">
                        <div class="w-10 h-10 rounded-full bg-red-500/20 flex items-center justify-center">
                            <i class="fas fa-calendar-times text-red-400"></i>
                        </div>
                        取消預約
                    </h3>
                </div>
                <form method="POST" class="p-6">
                    <input type="hidden" name="action" value="cancel">
                    <input type="hidden" name="booking_id" x-bind:value="cancelId">
                    
                    <div class="bg-slate-800 rounded-xl p-4 mb-4">
                        <div class="flex items-center gap-2 text-emerald-400 text-sm mb-2">
                            <i class="fas fa-info-circle"></i>
                            <span>取消後點數會立即退還給你</span>
                        </div>
                    </div>
                    
                    <div class="mb-6">
                        <label class="block text-sm text-slate-400 mb-2">取消原因 <span class="text-red-400">*必填</span></label>
                        <textarea name="cancel_reason" rows="3" x-model="cancelReason" required class="w-full bg-slate-800 border border-white/10 rounded-xl px-4 py-3 text-white focus:border-accent focus:ring-1 focus:ring-accent transition-all" placeholder="請說明取消原因..."></textarea>
                        <p x-show="cancelReason.trim() === ''" class="text-red-400 text-xs mt-1"><i class="fas fa-exclamation-circle mr-1"></i>請填寫取消原因</p>
                    </div>
                    
                    <div class="flex gap-3">
                        <button type="button" @click="showCancelModal = false" class="flex-1 py-3 rounded-xl bg-slate-700 hover:bg-slate-600 text-slate-300 font-bold transition-all">
                            <i class="fas fa-arrow-left mr-2"></i>算了
                        </button>
                        <button type="submit" :disabled="cancelReason.trim() === ''" :class="cancelReason.trim() === '' ? 'opacity-50 cursor-not-allowed' : ''" class="flex-1 py-3 rounded-xl bg-red-500 hover:bg-red-600 text-white font-bold transition-all">
                            <i class="fas fa-times mr-2"></i>確定取消
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <form method="GET" class="glass-card mb-12 p-6" x-data="{ selectedRegion: '<?php echo $filter_region; ?>' }">
        <div class="grid md:grid-cols-7 gap-4 items-end">
            <div class="md:col-span-1">
                <label class="block text-sm text-slate-400 mb-2">區域</label>
                <div class="relative">
                    <i class="fas fa-map absolute left-4 top-1/2 -translate-y-1/2 text-slate-500"></i>
                    <select name="region" x-model="selectedRegion" class="pl-10">
                        <option value="">全部區域</option>
                        <option value="north" <?php echo $filter_region == 'north' ? 'selected' : ''; ?>>北部</option>
                        <option value="central" <?php echo $filter_region == 'central' ? 'selected' : ''; ?>>中部</option>
                        <option value="south" <?php echo $filter_region == 'south' ? 'selected' : ''; ?>>南部</option>
                        <option value="east" <?php echo $filter_region == 'east' ? 'selected' : ''; ?>>東部</option>
                    </select>
                </div>
            </div>
            <div class="md:col-span-1">
                <label class="block text-sm text-slate-400 mb-2">場地</label>
                <div class="relative">
                    <i class="fas fa-location-dot absolute left-4 top-1/2 -translate-y-1/2 text-slate-500"></i>
                    <select name="venue" class="pl-10">
                        <option value="0">全部場地</option>
                        <?php foreach ($venues as $v): ?>
                            <option value="<?php echo $v['id']; ?>" 
                                    data-region="<?php echo $v['region']; ?>"
                                    <?php echo $filter_venue == $v['id'] ? 'selected' : ''; ?>
                                    x-show="!selectedRegion || selectedRegion === '<?php echo $v['region']; ?>'">
                                <?php echo htmlspecialchars($v['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="md:col-span-1">
                <label class="block text-sm text-slate-400 mb-2">教練</label>
                <div class="relative">
                    <i class="fas fa-user absolute left-4 top-1/2 -translate-y-1/2 text-slate-500"></i>
                    <select name="coach" class="pl-10">
                        <option value="0">所有教練</option>
                        <?php foreach ($coaches as $c): ?>
                            <option value="<?php echo $c['id']; ?>" <?php echo $filter_coach == $c['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($c['nickname'] ?: $c['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="md:col-span-1">
                <label class="block text-sm text-slate-400 mb-2">開始日期</label>
                <div class="relative">
                    <i class="fas fa-calendar absolute left-4 top-1/2 -translate-y-1/2 text-slate-500"></i>
                    <input type="date" name="date_from" id="date_from" value="<?php echo $filter_date_from; ?>" min="<?php echo date('Y-m-d'); ?>" class="pl-10">
                </div>
            </div>
            <div class="md:col-span-1">
                <label class="block text-sm text-slate-400 mb-2">結束日期</label>
                <div class="relative">
                    <i class="fas fa-calendar absolute left-4 top-1/2 -translate-y-1/2 text-slate-500"></i>
                    <input type="date" name="date_to" id="date_to" value="<?php echo $filter_date_to; ?>" min="<?php echo date('Y-m-d'); ?>" class="pl-10">
                </div>
            </div>
            <div class="md:col-span-2 flex gap-3">
                <button type="submit" class="btn btn-primary flex-1">
                    <i class="fas fa-search mr-2"></i> 搜尋
                </button>
                <a href="booking.php" class="btn btn-outline px-4" title="重置">
                    <i class="fas fa-redo"></i>
                </a>
            </div>
        </div>
    </form>

    <div x-data="{ 
        showCoachModal: false, 
        currentCoach: null,
        showBookingModal: false,
        bookingData: null,
        selectedSlots: [],
        slotWarning: '',
        toMins(t) { let [h, m] = t.split(':').map(Number); return h * 60 + m; },
        isConsecutive(arr) {
            if (arr.length <= 1) return true;
            const sorted = [...arr].sort();
            for (let i = 1; i < sorted.length; i++) {
                if (this.toMins(sorted[i]) - this.toMins(sorted[i-1]) !== 30) return false;
            }
            return true;
        },
        canSelect(t) {
            if (this.selectedSlots.length === 0) return true;
            const sorted = [...this.selectedSlots].sort();
            const first = sorted[0];
            const last = sorted[sorted.length - 1];
            const tm = this.toMins(t);
            return tm === this.toMins(first) - 30 || tm === this.toMins(last) + 30;
        },
        toggleSlot(t) {
            this.slotWarning = '';
            const idx = this.selectedSlots.indexOf(t);
            if (idx > -1) {
                // 取消選取：只允許取消頭尾，不允許取消中間造成斷裂
                const temp = [...this.selectedSlots];
                temp.splice(idx, 1);
                if (temp.length > 0 && !this.isConsecutive(temp)) {
                    this.slotWarning = '不能取消中間的時段，請從頭或尾取消';
                    return;
                }
                this.selectedSlots.splice(idx, 1);
            } else {
                if (!this.canSelect(t)) {
                    this.slotWarning = '只能選擇與已選時段相鄰的時段';
                    return;
                }
                this.selectedSlots.push(t);
            }
            this.selectedSlots.sort();
        },
        getEndTime(t) {
            let [h, m] = t.split(':').map(Number);
            let mins = h * 60 + m + 30;
            return String(Math.floor(mins / 60)).padStart(2, '0') + ':' + String(mins % 60).padStart(2, '0');
        },
        getSelectedTimeRange() {
            if (this.selectedSlots.length === 0) return '';
            const sorted = [...this.selectedSlots].sort();
            const first = sorted[0];
            const last = sorted[sorted.length - 1];
            return first + ' ~ ' + this.getEndTime(last);
        }
    }">
    <div class="grid md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
        <?php foreach ($available_slots as $slot): 
            $coach_level_label = $slot['coach_level'] ?? '教練';
            $display_name = $slot['coach_nickname'] ?: $slot['coach_name'];
            $cert_images = json_decode($slot['certification_images'] ?? '[]', true) ?: [];
            
            // 計算可用時段
            $slot_ids = explode(',', $slot['slot_ids']);
            $day_start_time = date('H:i', strtotime($slot['day_start']));
            $day_end_time = date('H:i', strtotime($slot['day_end']));
            
            // 使用實際可用的開放時段（避免顯示已被預約的時段）
            $available_times = $slot['open_times'] ? explode(',', $slot['open_times']) : [];
            // 如果沒有可用時段，跳過此卡片
            if (empty($available_times)) continue;
            
            // 預先計算每個30分鐘時段的場地費用
            $slot_costs = [];
            foreach ($available_times as $t) {
                $dt = $slot['class_date'] . ' ' . $t . ':00';
                $vc = calculateVenueFee($slot['venue_id'], $dt, 0.5);
                $type_label = 'default';
                $period_name = '';
                if (!empty($vc['breakdown'])) {
                    $type_label = $vc['breakdown'][0]['type'];
                    $period_name = $vc['breakdown'][0]['period_name'] ?? '';
                }
                $slot_costs[$t] = [
                    'venue' => round($vc['venue_fee']),
                    'light' => round($vc['light_fee']),
                    'surcharge' => round($vc['peak_surcharge'] ?? 0),
                    'total' => round($vc['total']),
                    'type' => $type_label,
                    'period' => $period_name
                ];
            }
        ?>
            <div class="group bg-slate-800/40 backdrop-blur-sm border border-white/5 rounded-2xl overflow-hidden hover:border-accent/50 hover:bg-slate-800/60 transition-all duration-300 flex flex-col h-full hover:-translate-y-1 hover:shadow-xl shadow-black/20">
                
                <!-- Coach Header -->
                <div class="p-6 flex items-center gap-4 border-b border-white/5">
                    <a href="coach_profile.php?id=<?php echo $slot['coach_id']; ?>" class="relative flex-shrink-0 group/avatar" title="查看教練詳細資訊">
                        <?php if ($slot['avatar']): ?>
                            <img src="/assets/images/<?php echo htmlspecialchars($slot['avatar']); ?>" class="w-14 h-14 rounded-full object-cover border-2 border-slate-700 group-hover/avatar:border-accent transition-colors">
                        <?php else: ?>
                            <div class="w-14 h-14 rounded-full bg-slate-700 flex items-center justify-center text-slate-500 border-2 border-transparent group-hover/avatar:border-accent transition-colors">
                                <i class="fas fa-user text-xl"></i>
                            </div>
                        <?php endif; ?>
                        <div class="absolute -bottom-1 -right-1 w-4 h-4 bg-green-500 rounded-full border-2 border-slate-800"></div>
                        <div class="absolute inset-0 rounded-full bg-accent/0 group-hover/avatar:bg-accent/20 flex items-center justify-center transition-colors">
                            <i class="fas fa-external-link-alt text-white opacity-0 group-hover/avatar:opacity-100 transition-opacity text-xs"></i>
                        </div>
                    </a>
                    <a href="coach_profile.php?id=<?php echo $slot['coach_id']; ?>" class="flex-1 hover:opacity-80 transition-opacity">
                        <h3 class="text-white font-bold text-lg leading-tight"><?php echo htmlspecialchars($display_name); ?></h3>
                        <?php if ($slot['coach_nickname'] && $slot['coach_name'] && $slot['coach_nickname'] !== $slot['coach_name']): ?>
                            <p class="text-slate-500 text-xs"><?php echo htmlspecialchars($slot['coach_name']); ?></p>
                        <?php endif; ?>
                        <div class="flex items-center gap-2 mt-1">
                            <span class="text-xs text-accent uppercase tracking-wider font-bold"><?php echo htmlspecialchars($slot['specialty'] ?? '教練'); ?></span>
                            <span class="text-xs px-2 py-0.5 rounded bg-slate-700 text-slate-300"><?php echo htmlspecialchars($coach_level_label); ?></span>
                        </div>
                    </a>
                    <a href="coach_profile.php?id=<?php echo $slot['coach_id']; ?>" class="text-slate-500 hover:text-accent transition-colors" title="查看教練詳細資訊">
                        <i class="fas fa-arrow-right"></i>
                    </a>
                </div>

                <!-- Info Body -->
                <div class="p-6 flex-grow">
                    <div class="space-y-3">
                        <div class="flex items-start gap-3">
                            <div class="w-8 h-8 rounded-lg bg-slate-700/50 flex items-center justify-center flex-shrink-0 text-slate-400">
                                <i class="fas fa-calendar"></i>
                            </div>
                            <div>
                                <div class="text-white font-bold"><?php echo date('m/d', strtotime($slot['class_date'])); ?> <span class="text-slate-400 font-normal"><?php echo ['日','一','二','三','四','五','六'][date('w', strtotime($slot['class_date']))]; ?></span></div>
                                <div class="text-accent text-lg font-bold"><?php echo $day_start_time; ?> - <?php echo $day_end_time; ?></div>
                            </div>
                        </div>
                        
                        <div class="flex items-center gap-3">
                            <div class="w-8 h-8 rounded-lg bg-slate-700/50 flex items-center justify-center flex-shrink-0 text-slate-400">
                                <i class="fas fa-map-pin"></i>
                            </div>
                            <div>
                                <div class="text-slate-300 text-sm"><?php echo htmlspecialchars($slot['venue_name']); ?></div>
                                <div class="text-slate-500 text-xs"><?php echo $regions[$slot['region']] ?? ''; ?></div>
                            </div>
                        </div>

                        <div class="flex items-center gap-3">
                            <div class="w-8 h-8 rounded-lg bg-accent/20 flex items-center justify-center flex-shrink-0 text-accent">
                                <i class="fas fa-dollar-sign"></i>
                            </div>
                            <div class="text-accent font-bold">NT$ <?php echo number_format($slot['display_price']); ?>/小時</div>
                        </div>
                    </div>
                </div>

                <!-- Footer Action -->
                <div class="p-4 bg-slate-900/50 border-t border-white/5">
                    <?php if ($current_credits > 0): 
                        $weekday = ['日','一','二','三','四','五','六'][date('w', strtotime($slot['class_date']))];
                        $booking_json = json_encode([
                            'coachName' => $display_name,
                            'date' => $slot['class_date'],
                            'dateDisplay' => date('Y/m/d', strtotime($slot['class_date'])) . ' (' . $weekday . ')',
                            'venue' => $slot['venue_name'],
                            'venueId' => (int)$slot['venue_id'],
                            'coachId' => (int)$slot['coach_id'],
                            'price' => (float)$slot['display_price'],
                            'slotIds' => $slot['slot_ids'],
                            'times' => $available_times,
                            'dayEnd' => $day_end_time,
                            'slotCosts' => $slot_costs
                        ], JSON_UNESCAPED_UNICODE);
                    ?>
                        <button type="button" 
                                @click="bookingData = <?php echo htmlspecialchars($booking_json, ENT_QUOTES); ?>; selectedSlots = []; showBookingModal = true;"
                                class="w-full py-3 rounded-xl bg-white/5 hover:bg-accent text-white font-bold transition-all flex items-center justify-center gap-2 group-hover:bg-accent">
                            選擇時段預約 <i class="fas fa-arrow-right"></i>
                        </button>
                    <?php else: ?>
                        <a href="buy_package.php" class="w-full py-3 rounded-xl bg-slate-800 text-slate-400 hover:text-white hover:bg-slate-700 text-sm flex items-center justify-center gap-2 transition-all">
                            <i class="fas fa-coins"></i> 點數不足，前往購買
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
        
        <!-- 預約時段選擇彈窗 -->
        <div x-show="showBookingModal" x-cloak 
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             class="fixed inset-0 z-[100] flex items-center justify-center p-4" 
             @keydown.escape.window="showBookingModal = false">
            <div class="absolute inset-0 bg-black/80 backdrop-blur-sm" @click="showBookingModal = false"></div>
            <div x-show="showBookingModal"
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0 scale-95"
                 x-transition:enter-end="opacity-100 scale-100"
                 x-transition:leave="transition ease-in duration-150"
                 x-transition:leave-start="opacity-100 scale-100"
                 x-transition:leave-end="opacity-0 scale-95"
                 class="relative bg-slate-900 border border-white/10 rounded-2xl w-full max-w-md max-h-[90vh] overflow-hidden shadow-2xl flex flex-col">
                <div class="p-6 border-b border-white/10 bg-slate-800 flex-shrink-0">
                    <h3 class="text-xl font-bold text-white">選擇上課時段</h3>
                    <p class="text-slate-400 text-sm mt-1" x-text="bookingData?.coachName + ' · ' + bookingData?.dateDisplay"></p>
                </div>
                <form method="POST" id="bookingForm" class="flex flex-col overflow-hidden flex-1">
                    <input type="hidden" name="action" value="book">
                    <input type="hidden" name="coach_id" :value="bookingData?.coachId">
                    <input type="hidden" name="venue_id" :value="bookingData?.venueId">
                    <input type="hidden" name="book_date" :value="bookingData?.date">
                    <input type="hidden" name="slot_ids" :value="bookingData?.slotIds">
                    <input type="hidden" name="selected_slots" :value="JSON.stringify(selectedSlots)">
                    
                    <div class="p-6 space-y-4 overflow-y-auto flex-1">
                    <div>
                        <label class="block text-sm text-slate-400 mb-3">點擊選擇時段（必須連續，不可跳選）</label>
                        <div class="grid grid-cols-3 sm:grid-cols-4 gap-2">
                            <template x-for="(t, index) in bookingData?.times" :key="t">
                                <button type="button" 
                                        @click="toggleSlot(t)"
                                        :class="{
                                            'bg-accent text-white border-accent shadow-lg shadow-accent/20': selectedSlots.includes(t),
                                            'bg-slate-800 text-slate-300 border-slate-700 hover:border-accent/50': !selectedSlots.includes(t) && (selectedSlots.length === 0 || canSelect(t)),
                                            'bg-slate-800/40 text-slate-600 border-slate-800 cursor-not-allowed': selectedSlots.length > 0 && !selectedSlots.includes(t) && !canSelect(t)
                                        }"
                                        class="py-2.5 px-1.5 rounded-lg text-xs font-bold transition-all border-2 flex flex-col items-center min-w-0">
                                    <span x-text="t"></span>
                                    <span class="text-[10px] opacity-60" x-text="'~' + getEndTime(t)"></span>
                                    <span class="text-[9px] mt-0.5 opacity-50" 
                                          :class="bookingData?.slotCosts?.[t]?.type === 'peak' ? 'text-amber-400 opacity-80' : ''"
                                          x-text="bookingData?.slotCosts?.[t]?.type === 'peak' ? '尖峰' : (bookingData?.slotCosts?.[t]?.type === 'off-peak' ? '離峰' : '')"></span>
                                </button>
                            </template>
                        </div>
                        <!-- 警告訊息 -->
                        <div x-show="slotWarning" x-transition class="mt-2 px-3 py-2 rounded-lg bg-red-500/10 border border-red-500/20 text-red-400 text-xs flex items-center gap-2">
                            <i class="fas fa-exclamation-triangle"></i>
                            <span x-text="slotWarning"></span>
                        </div>
                        <p class="text-xs text-slate-500 mt-2">
                            <i class="fas fa-info-circle mr-1"></i>每個時段 30 分鐘，只能選擇連續時段
                        </p>
                    </div>
                    
                    <div class="bg-slate-800 rounded-xl p-4" x-show="selectedSlots.length > 0" x-data="{
                        getVenueFee() {
                            if (!bookingData?.slotCosts) return 0;
                            return selectedSlots.reduce((sum, t) => sum + (bookingData.slotCosts[t]?.venue || 0), 0);
                        },
                        getLightFee() {
                            if (!bookingData?.slotCosts) return 0;
                            return selectedSlots.reduce((sum, t) => sum + (bookingData.slotCosts[t]?.light || 0), 0);
                        },
                        getSurcharge() {
                            if (!bookingData?.slotCosts) return 0;
                            return selectedSlots.reduce((sum, t) => sum + (bookingData.slotCosts[t]?.surcharge || 0), 0);
                        },
                        getCoachFee() {
                            return Math.round((bookingData?.price || 0) * selectedSlots.length * 0.5);
                        },
                        getTotal() {
                            return this.getCoachFee() + this.getVenueFee() + this.getLightFee() + this.getSurcharge();
                        },
                        hasPeak() {
                            if (!bookingData?.slotCosts) return false;
                            return selectedSlots.some(t => bookingData.slotCosts[t]?.type === 'peak');
                        },
                        hasOffPeak() {
                            if (!bookingData?.slotCosts) return false;
                            return selectedSlots.some(t => bookingData.slotCosts[t]?.type === 'off-peak');
                        }
                    }">
                        <div class="flex justify-between items-center mb-2">
                            <span class="text-slate-400 text-sm">場地</span>
                            <span class="text-white text-sm" x-text="bookingData?.venue"></span>
                        </div>
                        <div class="flex justify-between items-center mb-2">
                            <span class="text-slate-400 text-sm">已選時段</span>
                            <span class="text-white text-sm" x-text="getSelectedTimeRange()"></span>
                        </div>
                        <div class="flex justify-between items-center mb-2">
                            <span class="text-slate-400 text-sm">上課時長</span>
                            <span class="text-white text-sm" x-text="(selectedSlots.length * 0.5) + ' 小時'"></span>
                        </div>
                        
                        <div class="border-t border-white/10 mt-3 pt-3 space-y-1.5">
                            <div class="text-xs text-slate-500 font-bold mb-2">費用明細</div>
                            <div class="flex justify-between items-center">
                                <span class="text-slate-400 text-sm"><i class="fas fa-user-tie text-accent mr-1 text-xs"></i>教練費</span>
                                <span class="text-white text-sm" x-text="'$' + getCoachFee().toLocaleString()"></span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-slate-400 text-sm">
                                    <i class="fas fa-building text-blue-400 mr-1 text-xs"></i>場地費
                                </span>
                                <span class="text-white text-sm" x-text="'$' + getVenueFee().toLocaleString()"></span>
                            </div>
                            <div class="flex justify-between items-center" x-show="getLightFee() > 0">
                                <span class="text-slate-400 text-sm"><i class="fas fa-lightbulb text-yellow-400 mr-1 text-xs"></i>燈光費</span>
                                <span class="text-white text-sm" x-text="'$' + getLightFee().toLocaleString()"></span>
                            </div>
                            <div class="flex justify-between items-center" x-show="getSurcharge() > 0">
                                <span class="text-amber-400 text-sm"><i class="fas fa-fire text-amber-400 mr-1 text-xs"></i>尖峰使用費</span>
                                <span class="text-amber-400 text-sm" x-text="'+$' + getSurcharge().toLocaleString()"></span>
                            </div>
                        </div>
                        
                        <div class="flex justify-between items-center pt-3 mt-3 border-t border-white/10">
                            <span class="text-slate-400 font-bold">合計扣除點數</span>
                            <span class="text-accent font-bold text-xl" x-text="getTotal().toLocaleString() + ' 點'"></span>
                        </div>
                        <div class="text-xs text-slate-500 mt-2 text-right">
                            目前剩餘 <span class="text-white font-bold"><?php echo number_format($current_credits); ?></span> 點，預約後剩 <span class="text-white font-bold" x-text="(<?php echo $current_credits; ?> - getTotal()).toLocaleString()"></span> 點
                        </div>
                        <div class="mt-2 p-2 rounded-lg bg-red-500/10 border border-red-500/20 text-red-400 text-xs" x-show="getTotal() > <?php echo $current_credits; ?>">
                            <i class="fas fa-exclamation-triangle mr-1"></i>點數不足，請先儲值
                        </div>
                    </div>
                    
                    <div x-show="selectedSlots.length === 0" class="bg-slate-800/50 rounded-xl p-4 text-center text-slate-500">
                        <i class="fas fa-hand-pointer text-2xl mb-2"></i>
                        <p>請點擊上方時段進行選擇</p>
                    </div>
                    </div>
                    
                    <div class="flex gap-3 p-6 pt-4 border-t border-white/10 bg-slate-900 flex-shrink-0">
                        <button type="button" @click="showBookingModal = false; selectedSlots = [];" class="flex-1 py-3 rounded-xl bg-slate-700 text-slate-300 font-bold">取消</button>
                        <button type="submit" :disabled="selectedSlots.length === 0" :class="selectedSlots.length === 0 ? 'opacity-50 cursor-not-allowed' : ''" class="flex-1 py-3 rounded-xl bg-accent text-white font-bold">確定預約</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- 教練資料彈出視窗 -->
        <div x-show="showCoachModal" style="display:none" class="fixed inset-0 z-50 flex items-center justify-center p-4" @keydown.escape.window="showCoachModal = false">
            <div x-show="showCoachModal" x-transition.opacity class="absolute inset-0 bg-black/80 backdrop-blur-sm" @click="showCoachModal = false"></div>
            <div x-show="showCoachModal" x-transition.scale class="relative w-full max-w-lg bg-slate-900 border border-white/10 rounded-2xl shadow-2xl overflow-hidden">
                <div class="p-6 border-b border-white/10 bg-slate-800 flex justify-between items-center">
                    <h3 class="text-xl font-bold text-white">教練資料</h3>
                    <button @click="showCoachModal = false" class="text-slate-400 hover:text-white"><i class="fas fa-times text-xl"></i></button>
                </div>
                <div class="p-6">
                    <div class="flex items-center gap-4 mb-6">
                        <template x-if="currentCoach && currentCoach.avatar">
                            <img :src="'/assets/images/' + currentCoach.avatar" class="w-20 h-20 rounded-full object-cover border-2 border-accent">
                        </template>
                        <template x-if="currentCoach && !currentCoach.avatar">
                            <div class="w-20 h-20 rounded-full bg-slate-700 flex items-center justify-center text-slate-500 border-2 border-accent">
                                <i class="fas fa-user text-3xl"></i>
                            </div>
                        </template>
                        <div>
                            <h4 class="text-2xl font-bold text-white" x-text="currentCoach?.name"></h4>
                            <span class="text-xs px-2 py-0.5 rounded bg-accent/20 text-accent" x-text="currentCoach?.level"></span>
                        </div>
                    </div>
                    <div class="space-y-4" x-data="{ showCertImage: false, certImageUrl: '' }">
                        <!-- 聯絡方式（教練確認後才顯示） -->
                        <div class="p-3 bg-slate-800 rounded-xl text-center">
                            <i class="fas fa-lock text-slate-600 mr-1"></i>
                            <span class="text-slate-500 text-sm">教練確認課程後即可查看聯絡方式</span>
                        </div>
                        
                        <div x-show="currentCoach?.specialty">
                            <label class="text-xs text-slate-500">專長</label>
                            <p class="text-white" x-text="currentCoach?.specialty"></p>
                        </div>
                        <div x-show="currentCoach?.certifications">
                            <label class="text-xs text-slate-500">證照</label>
                            <p class="text-accent cursor-pointer hover:underline" 
                               @click="if(currentCoach?.certImages?.length > 0) { showCertImage = true; certImageUrl = '/assets/images/' + currentCoach.certImages[0]; }"
                               x-text="currentCoach?.certifications"></p>
                        </div>
                        <div x-show="showCertImage" class="fixed inset-0 z-[60] flex items-center justify-center p-4" @click="showCertImage = false">
                            <div class="absolute inset-0 bg-black/90"></div>
                            <img :src="certImageUrl" class="relative max-w-full max-h-[80vh] rounded-lg shadow-2xl">
                        </div>
                    </div>
                </div>
                <div class="p-4 border-t border-white/10 bg-slate-800">
                    <button @click="showCoachModal = false" class="btn btn-primary w-full">關閉</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Empty State -->
    <?php if (count($available_slots) == 0): ?>
        <div class="text-center py-24 glass-card">
            <div class="w-20 h-20 bg-slate-800 rounded-full flex items-center justify-center mx-auto mb-6">
                <i class="fas fa-search text-3xl text-slate-600"></i>
            </div>
            <h3 class="text-2xl font-bold text-white mb-2">找不到符合的時段</h3>
            <p class="text-slate-400">試著切換日期，或查看其他教練的課程。</p>
        </div>
    <?php endif; ?>
</div>

<script>
// 日期範圍驗證：結束日期不能早於開始日期
const dateFrom = document.getElementById('date_from');
const dateTo = document.getElementById('date_to');
if (dateFrom && dateTo) {
    dateFrom.addEventListener('change', function() {
        if (this.value) {
            dateTo.min = this.value;
            if (dateTo.value && dateTo.value < this.value) {
                dateTo.value = this.value;
            }
        }
    });
    dateTo.addEventListener('change', function() {
        if (this.value && dateFrom.value && this.value < dateFrom.value) {
            this.value = dateFrom.value;
        }
    });
    // 初始化：如果已有開始日期，設定結束日期的 min
    if (dateFrom.value) {
        dateTo.min = dateFrom.value;
    }
}
</script>
<?php require_once '../includes/footer.php'; ?>
