<?php
require_once '../config.php';
requireRole('student');

$student_id = $_SESSION['user_id'];
$message = '';
$error = '';

// 懶性觸發：將所有已過期的待簽到自動標記為完成
try {
    $pdo->prepare("UPDATE bookings SET status = 'completed', completed_at = NOW() WHERE status = 'pending_signin' AND signin_expires_at IS NOT NULL AND signin_expires_at < NOW()")->execute();
} catch (Exception $e) { error_log("auto-complete expired signin: " . $e->getMessage()); }

// 處理簽到動作
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';
    $booking_id = intval($_POST['booking_id'] ?? 0);

    try {
        if ($action == 'confirm') {
            // 學員簽到確認 → 改為已完成
            $stmt = $pdo->prepare("UPDATE bookings SET status = 'completed', completed_at = NOW(), check_in_time = NOW() WHERE id = ? AND student_id = ? AND status = 'pending_signin'");
            $stmt->execute([$booking_id, $student_id]);
            if ($stmt->rowCount() > 0) {
                $message = '已完成簽到，課程狀態已更新為「已完成」。';
            } else {
                $error = '簽到失敗，此筆紀錄已處理或不存在。';
            }
        } elseif ($action == 'dispute') {
            // 學員異議（例如未上過課）→ 通知管理員處理
            $reason = trim($_POST['dispute_reason'] ?? '');
            if ($reason === '') {
                $error = '請填寫異議原因';
            } else {
                // 取得補單資訊
                $b = $pdo->prepare("SELECT b.*, s.start_time, s.end_time, u.name as student_name FROM bookings b JOIN schedules s ON b.schedule_id = s.id JOIN users u ON b.student_id = u.id WHERE b.id = ? AND b.student_id = ? AND b.status = 'pending_signin'");
                $b->execute([$booking_id, $student_id]);
                $booking = $b->fetch();

                if (!$booking) {
                    $error = '找不到此紀錄或狀態已變更。';
                } else {
                    // 不改狀態，加上學員備註；通知所有管理員
                    $pdo->prepare("UPDATE bookings SET student_feedback = ? WHERE id = ?")->execute(["【異議】" . $reason, $booking_id]);
                    $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin' AND is_active = 1")->fetchAll(PDO::FETCH_COLUMN);
                    $wk = ['日','一','二','三','四','五','六'];
                    $d = date('m/d', strtotime($booking['start_time'])) . '(' . $wk[date('w', strtotime($booking['start_time']))] . ')';
                    $t = date('H:i', strtotime($booking['start_time'])) . '-' . date('H:i', strtotime($booking['end_time']));
                    foreach ($admins as $aid) {
                        sendNotification($aid, 'system', '補單異議',
                            "學員 {$booking['student_name']} 對 {$d} {$t} 的補單提出異議：{$reason}",
                            '/admin/settings.php?tab=students');
                    }
                    $message = '已提交異議，管理員將儘快處理。';
                }
            }
        }
    } catch (Exception $e) {
        $error = '操作失敗: ' . $e->getMessage();
    }
}

// 查詢待簽到的補單
$stmt = $pdo->prepare("
    SELECT b.*, s.start_time, s.end_time, s.duration_hours,
           u.name as coach_name, u.nickname as coach_nickname,
           v.name as venue_name
    FROM bookings b
    JOIN schedules s ON b.schedule_id = s.id
    JOIN users u ON s.coach_id = u.id
    JOIN venues v ON s.venue_id = v.id
    WHERE b.student_id = ? AND b.status = 'pending_signin'
    ORDER BY b.signin_expires_at ASC
");
$stmt->execute([$student_id]);
$pending = $stmt->fetchAll();

$page_title = '課程簽到';
require_once '../includes/header.php';
?>

<div class="container py-12">
    <div class="mb-8">
        <h1 class="text-3xl font-bold text-white">課程簽到</h1>
        <p class="text-slate-400 mt-2">管理員為您補建的課程紀錄，請於 24 小時內確認簽到</p>
    </div>

    <?php if ($message): ?>
    <div class="mb-6 p-4 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-400">
        <i class="fas fa-check-circle mr-2"></i><?php echo htmlspecialchars($message); ?>
    </div>
    <?php endif; ?>
    <?php if ($error): ?>
    <div class="mb-6 p-4 rounded-xl bg-red-500/10 border border-red-500/20 text-red-400">
        <i class="fas fa-exclamation-circle mr-2"></i><?php echo htmlspecialchars($error); ?>
    </div>
    <?php endif; ?>

    <?php if (empty($pending)): ?>
    <div class="glass-card p-12 text-center text-slate-500">
        <i class="fas fa-check-double text-5xl mb-4"></i>
        <p class="text-lg">目前沒有需要簽到的課程紀錄</p>
    </div>
    <?php else: ?>
    <div class="space-y-4" x-data="{ disputeId: null, reason: '' }">
        <?php foreach ($pending as $p): 
            $wk = ['日','一','二','三','四','五','六'];
            $d = date('Y/m/d', strtotime($p['start_time'])) . ' (' . $wk[date('w', strtotime($p['start_time']))] . ')';
            $t = date('H:i', strtotime($p['start_time'])) . '-' . date('H:i', strtotime($p['end_time']));
            $expires_ts = strtotime($p['signin_expires_at']);
            $remaining = max(0, $expires_ts - time());
            $hours_left = floor($remaining / 3600);
            $mins_left = floor(($remaining % 3600) / 60);
        ?>
        <div class="glass-card p-6 border-l-4 border-amber-500">
            <div class="flex justify-between items-start gap-4 flex-wrap">
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2 mb-3">
                        <span class="px-3 py-1 rounded-full text-xs font-bold bg-amber-500/20 text-amber-400">
                            <i class="fas fa-clock mr-1"></i>待簽到
                        </span>
                        <span class="text-xs text-slate-400">
                            剩餘 <?php echo $hours_left; ?> 小時 <?php echo $mins_left; ?> 分鐘
                        </span>
                    </div>
                    <div class="grid md:grid-cols-2 gap-3 text-sm">
                        <div><i class="fas fa-calendar text-accent w-5"></i> <span class="text-slate-400">日期：</span><span class="text-white font-bold"><?php echo $d; ?></span></div>
                        <div><i class="fas fa-clock text-accent w-5"></i> <span class="text-slate-400">時間：</span><span class="text-white font-bold"><?php echo $t; ?></span></div>
                        <div><i class="fas fa-user text-accent w-5"></i> <span class="text-slate-400">教練：</span><span class="text-white"><?php echo htmlspecialchars($p['coach_nickname'] ?: $p['coach_name']); ?></span></div>
                        <div><i class="fas fa-map-marker text-accent w-5"></i> <span class="text-slate-400">場地：</span><span class="text-white"><?php echo htmlspecialchars($p['venue_name']); ?></span></div>
                    </div>
                    <div class="mt-3 p-3 bg-slate-800/50 rounded-lg text-xs">
                        <div class="text-slate-400 mb-1">費用明細</div>
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-2 text-white">
                            <span>教練費：<b><?php echo number_format($p['coach_fee']); ?></b></span>
                            <span>場地費：<b><?php echo number_format($p['venue_fee']); ?></b></span>
                            <span>燈光費：<b><?php echo number_format($p['light_fee']); ?></b></span>
                            <?php if ($p['peak_surcharge'] > 0): ?>
                            <span>尖峰費：<b><?php echo number_format($p['peak_surcharge']); ?></b></span>
                            <?php endif; ?>
                        </div>
                        <div class="mt-2 pt-2 border-t border-slate-700 text-accent font-bold">
                            合計扣除：<?php echo number_format($p['credits_deducted']); ?> 點
                        </div>
                    </div>
                </div>
                <div class="flex flex-col gap-2 w-full md:w-auto">
                    <form method="POST" class="contents">
                        <input type="hidden" name="action" value="confirm">
                        <input type="hidden" name="booking_id" value="<?php echo $p['id']; ?>">
                        <button type="submit" class="px-6 py-2.5 rounded-lg bg-emerald-500 hover:bg-emerald-600 text-white font-bold text-sm transition-all whitespace-nowrap">
                            <i class="fas fa-check mr-1"></i>確認簽到
                        </button>
                    </form>
                    <button type="button" @click="disputeId = <?php echo $p['id']; ?>; reason = ''" 
                            class="px-6 py-2.5 rounded-lg bg-red-500/20 hover:bg-red-500/30 text-red-400 font-bold text-sm transition-all whitespace-nowrap">
                        <i class="fas fa-flag mr-1"></i>提出異議
                    </button>
                </div>
            </div>

            <!-- 異議表單 -->
            <div x-show="disputeId === <?php echo $p['id']; ?>" x-transition class="mt-4 p-4 bg-red-500/5 border border-red-500/20 rounded-lg">
                <form method="POST">
                    <input type="hidden" name="action" value="dispute">
                    <input type="hidden" name="booking_id" value="<?php echo $p['id']; ?>">
                    <label class="block text-sm text-slate-300 mb-2">請說明異議原因（將通知管理員處理）</label>
                    <textarea name="dispute_reason" x-model="reason" rows="3" required
                              class="w-full bg-slate-900 border border-slate-700 rounded-lg px-3 py-2 text-white text-sm"
                              placeholder="例如：未上過此堂課、時間不正確..."></textarea>
                    <div class="flex gap-2 mt-3">
                        <button type="submit" class="px-4 py-2 rounded-lg bg-red-500 hover:bg-red-600 text-white text-sm font-bold">提交異議</button>
                        <button type="button" @click="disputeId = null" class="px-4 py-2 rounded-lg bg-slate-700 text-slate-300 text-sm">取消</button>
                    </div>
                </form>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<?php require_once '../includes/footer.php'; ?>
