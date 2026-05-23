<?php
require_once '../config.php';
requireRole('student');

$student_id = $_SESSION['user_id'];
$message = $_SESSION['invite_message'] ?? '';
$error = $_SESSION['invite_error'] ?? '';
unset($_SESSION['invite_message'], $_SESSION['invite_error']);

// 取得學員點數
$u = $pdo->prepare("SELECT credits FROM users WHERE id = ?");
$u->execute([$student_id]);
$user = $u->fetch();
$current_credits = (float)$user['credits'];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        // 接受邀請 → 建立 booking（pending，待教練確認無異議後執行）
        if ($action == 'accept' || $action == 'accept_group') {
            $schedule_ids = [];
            if ($action == 'accept') {
                $schedule_ids[] = intval($_POST['schedule_id']);
            } else {
                $group_id = $_POST['group_id'] ?? '';
                if ($group_id) {
                    $stmt = $pdo->prepare("SELECT id FROM schedules WHERE recurring_group_id = ? AND invited_student_id = ? AND status = 'invited'");
                    $stmt->execute([$group_id, $student_id]);
                    $schedule_ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
                }
            }

            if (empty($schedule_ids)) throw new Exception('找不到有效的邀請');

            $pdo->beginTransaction();
            $accepted_count = 0;
            $total_deducted = 0;

            foreach ($schedule_ids as $sid) {
                // 取得排程資訊
                $ss = $pdo->prepare("SELECT s.*, COALESCE(cp.base_hourly_rate, 1500) as hourly_rate FROM schedules s LEFT JOIN coach_profiles cp ON s.coach_id = cp.user_id WHERE s.id = ? AND s.invited_student_id = ? AND s.status = 'invited'");
                $ss->execute([$sid, $student_id]);
                $sch = $ss->fetch();
                if (!$sch) continue;

                // 計算費用
                $coach_fee = round($sch['hourly_rate'] * $sch['duration_hours'], 2);
                $venue_cost = calculateVenueFee($sch['venue_id'], $sch['start_time'], $sch['duration_hours']);
                $venue_fee = (float)$venue_cost['venue_fee'];
                $light_fee = (float)$venue_cost['light_fee'];
                $peak_surcharge = (float)($venue_cost['peak_surcharge'] ?? 0);
                $total_cost = round($coach_fee + $venue_fee + $light_fee + $peak_surcharge, 2);

                // 檢查點數（每筆分別扣）
                $cc = $pdo->prepare("SELECT credits FROM users WHERE id = ?");
                $cc->execute([$student_id]);
                $balance = (float)$cc->fetchColumn();
                if ($balance < $total_cost) {
                    throw new Exception("點數不足（第 " . ($accepted_count + 1) . " 筆需 {$total_cost} 點，目前 {$balance} 點）");
                }

                // 更新 schedule
                $pdo->prepare("UPDATE schedules SET status = 'booked', venue_fee = ?, light_fee = ?, total_fee = ? WHERE id = ?")
                    ->execute([$venue_fee, $light_fee, $total_cost, $sid]);

                // 建立 booking（pending → 等教練最終確認；或直接 confirmed 因為是教練發起）
                $pdo->prepare("INSERT INTO bookings (schedule_id, student_id, credits_deducted, coach_fee, venue_fee, light_fee, peak_surcharge, status, confirmed_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'confirmed', NOW())")
                    ->execute([$sid, $student_id, $total_cost, $coach_fee, $venue_fee, $light_fee, $peak_surcharge]);

                // 扣除點數
                $pdo->prepare("UPDATE users SET credits = credits - ? WHERE id = ?")->execute([$total_cost, $student_id]);

                $accepted_count++;
                $total_deducted += $total_cost;
            }

            $pdo->commit();

            // 通知教練
            $first_sched = $pdo->prepare("SELECT coach_id, start_time FROM schedules WHERE id = ?");
            $first_sched->execute([$schedule_ids[0]]);
            $fs = $first_sched->fetch();
            if ($fs) {
                $student_name = $_SESSION['name'] ?? '學員';
                sendNotification($fs['coach_id'], 'booking_confirmed', '學員已同意課程邀請',
                    "{$student_name} 已接受 {$accepted_count} 堂課程邀請（共扣除 " . number_format($total_deducted) . " 點）",
                    '/coach/schedule.php');
            }

            $_SESSION['invite_message'] = "已接受 {$accepted_count} 堂課（共扣除 " . number_format($total_deducted) . " 點）";
            header('Location: invites.php');
            exit;
        }

        // 拒絕邀請（刪除排程）
        elseif ($action == 'decline') {
            $schedule_id = intval($_POST['schedule_id']);
            $reason = trim($_POST['reason'] ?? '');
            
            $ss = $pdo->prepare("SELECT coach_id, start_time, end_time FROM schedules WHERE id = ? AND invited_student_id = ? AND status = 'invited'");
            $ss->execute([$schedule_id, $student_id]);
            $sch = $ss->fetch();

            if (!$sch) throw new Exception('找不到邀請');

            $pdo->prepare("DELETE FROM schedules WHERE id = ?")->execute([$schedule_id]);

            // 通知教練
            $student_name = $_SESSION['name'] ?? '學員';
            $wk = ['日','一','二','三','四','五','六'];
            $d = date('m/d', strtotime($sch['start_time'])) . '(' . $wk[date('w', strtotime($sch['start_time']))] . ')';
            $t = date('H:i', strtotime($sch['start_time'])) . '-' . date('H:i', strtotime($sch['end_time']));
            sendNotification($sch['coach_id'], 'booking_cancelled', '學員婉拒邀請',
                "{$student_name} 婉拒了 {$d} {$t} 的課程邀請" . ($reason ? "，原因：{$reason}" : ''),
                '/coach/invite.php');

            $_SESSION['invite_message'] = '已婉拒此邀請';
            header('Location: invites.php');
            exit;
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['invite_error'] = '操作失敗: ' . $e->getMessage();
        header('Location: invites.php');
        exit;
    }
}

// 查詢教練的邀請
$stmt = $pdo->prepare("
    SELECT s.*,
           u.name as coach_name, u.nickname as coach_nickname,
           v.name as venue_name, v.region,
           COALESCE(cp.base_hourly_rate, 1500) as hourly_rate
    FROM schedules s
    JOIN users u ON s.coach_id = u.id
    JOIN venues v ON s.venue_id = v.id
    LEFT JOIN coach_profiles cp ON s.coach_id = cp.user_id
    WHERE s.invited_student_id = ? AND s.status = 'invited' AND s.start_time >= NOW()
    ORDER BY s.start_time ASC
");
$stmt->execute([$student_id]);
$invites = $stmt->fetchAll();

// 為每筆計算費用
foreach ($invites as &$inv) {
    $coach_fee = round($inv['hourly_rate'] * $inv['duration_hours'], 2);
    $venue_cost = calculateVenueFee($inv['venue_id'], $inv['start_time'], $inv['duration_hours']);
    $inv['calc_coach_fee'] = $coach_fee;
    $inv['calc_venue_fee'] = (float)$venue_cost['venue_fee'];
    $inv['calc_light_fee'] = (float)$venue_cost['light_fee'];
    $inv['calc_peak'] = (float)($venue_cost['peak_surcharge'] ?? 0);
    $inv['calc_total'] = round($coach_fee + $inv['calc_venue_fee'] + $inv['calc_light_fee'] + $inv['calc_peak'], 2);
}
unset($inv);

// 分組
$groups = [];
$standalone = [];
foreach ($invites as $inv) {
    if ($inv['recurring_group_id']) {
        $groups[$inv['recurring_group_id']][] = $inv;
    } else {
        $standalone[] = $inv;
    }
}

require_once '../includes/header.php';
?>

<div class="container py-12">
    <div class="mb-8 flex justify-between items-center flex-wrap gap-4">
        <div>
            <h1 class="text-3xl font-bold text-white">教練邀請</h1>
            <p class="text-slate-400 mt-2">教練為您安排的課程，同意後將扣除對應點數並完成預約</p>
        </div>
        <div class="bg-gradient-to-r from-slate-800 to-slate-900 px-6 py-3 rounded-xl border border-white/10">
            <span class="text-slate-400 text-sm">目前點數</span>
            <span class="text-3xl font-bold text-accent ml-2"><?php echo number_format($current_credits); ?></span>
            <span class="text-slate-500 text-xs ml-1">點</span>
        </div>
    </div>

    <?php if ($message): ?>
    <div class="mb-6 p-4 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-400"><i class="fas fa-check-circle mr-2"></i><?php echo htmlspecialchars($message); ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
    <div class="mb-6 p-4 rounded-xl bg-red-500/10 border border-red-500/20 text-red-400"><i class="fas fa-exclamation-circle mr-2"></i><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <?php if (empty($invites)): ?>
    <div class="glass-card p-12 text-center text-slate-500">
        <i class="fas fa-inbox text-5xl mb-4"></i>
        <p class="text-lg">目前沒有教練邀請</p>
    </div>
    <?php else: ?>

    <!-- 重複邀請組 -->
    <?php foreach ($groups as $gid => $group): 
        $first = $group[0];
        $wk = ['日','一','二','三','四','五','六'];
        $group_total = array_sum(array_column($group, 'calc_total'));
    ?>
    <div class="glass-card p-6 mb-4 border-l-4 border-blue-500" x-data="{ showDecline: false, declineId: null, reason: '' }">
        <div class="flex justify-between items-start mb-4 gap-3 flex-wrap">
            <div>
                <div class="flex items-center gap-2 mb-2 flex-wrap">
                    <span class="px-3 py-1 rounded-full text-xs font-bold bg-blue-500/20 text-blue-400"><i class="fas fa-sync-alt mr-1"></i>重複邀請 <?php echo count($group); ?> 堂</span>
                    <span class="text-xl font-bold text-white"><?php echo htmlspecialchars($first['coach_nickname'] ?: $first['coach_name']); ?> 教練</span>
                </div>
                <div class="text-sm text-slate-400">
                    <i class="fas fa-map-marker-alt mr-1"></i><?php echo htmlspecialchars($first['venue_name']); ?>
                    · 每週 <?php echo $wk[date('w', strtotime($first['start_time']))]; ?>
                    <?php echo date('H:i', strtotime($first['start_time'])); ?>-<?php echo date('H:i', strtotime($first['end_time'])); ?>
                </div>
            </div>
            <div class="text-right">
                <div class="text-xs text-slate-400">合計扣除</div>
                <div class="text-2xl font-bold text-accent"><?php echo number_format($group_total); ?></div>
                <div class="text-xs text-slate-500">點</div>
            </div>
        </div>

        <!-- 課程列表 -->
        <div class="grid grid-cols-2 md:grid-cols-4 gap-2 mb-4">
            <?php foreach ($group as $inv): ?>
            <div class="p-2 bg-slate-800/50 rounded-lg text-xs">
                <div class="text-white font-bold"><?php echo date('m/d', strtotime($inv['start_time'])); ?> (<?php echo $wk[date('w', strtotime($inv['start_time']))]; ?>)</div>
                <div class="text-slate-400">每堂 <?php echo number_format($inv['calc_total']); ?> 點</div>
            </div>
            <?php endforeach; ?>
        </div>

        <?php if ($first['notes']): ?>
        <div class="mb-4 p-3 bg-slate-800/30 rounded-lg text-xs text-slate-300">
            <i class="fas fa-sticky-note mr-1 text-amber-400"></i>備註：<?php echo htmlspecialchars($first['notes']); ?>
        </div>
        <?php endif; ?>

        <div class="flex gap-2 flex-wrap">
            <form method="POST" onsubmit="return confirm('確認接受全部 <?php echo count($group); ?> 堂課？將扣除 <?php echo number_format($group_total); ?> 點');">
                <input type="hidden" name="action" value="accept_group">
                <input type="hidden" name="group_id" value="<?php echo $gid; ?>">
                <button type="submit" class="px-6 py-2.5 rounded-lg bg-emerald-500 hover:bg-emerald-600 text-white font-bold text-sm" <?php echo $current_credits < $group_total ? 'disabled' : ''; ?>>
                    <i class="fas fa-check mr-1"></i>全部接受
                </button>
            </form>
            <?php if ($current_credits < $group_total): ?>
            <span class="text-xs text-red-400 self-center">點數不足，尚需 <?php echo number_format($group_total - $current_credits); ?> 點</span>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>

    <!-- 單次邀請 -->
    <?php foreach ($standalone as $inv): 
        $wk = ['日','一','二','三','四','五','六'];
    ?>
    <div class="glass-card p-6 mb-4 border-l-4 border-accent" x-data="{ showDecline: false, reason: '' }">
        <div class="flex justify-between items-start gap-4 flex-wrap">
            <div class="flex-1 min-w-0">
                <div class="flex items-center gap-2 mb-3 flex-wrap">
                    <span class="px-3 py-1 rounded-full text-xs font-bold bg-amber-500/20 text-amber-400"><i class="fas fa-envelope mr-1"></i>邀請中</span>
                    <span class="text-xl font-bold text-white"><?php echo htmlspecialchars($inv['coach_nickname'] ?: $inv['coach_name']); ?> 教練</span>
                </div>
                <div class="grid md:grid-cols-2 gap-2 text-sm">
                    <div><i class="fas fa-calendar text-accent w-5"></i> <span class="text-slate-400">日期：</span><span class="text-white font-bold"><?php echo date('Y/m/d', strtotime($inv['start_time'])); ?> (<?php echo $wk[date('w', strtotime($inv['start_time']))]; ?>)</span></div>
                    <div><i class="fas fa-clock text-accent w-5"></i> <span class="text-slate-400">時間：</span><span class="text-white font-bold"><?php echo date('H:i', strtotime($inv['start_time'])); ?>-<?php echo date('H:i', strtotime($inv['end_time'])); ?></span></div>
                    <div><i class="fas fa-map-marker text-accent w-5"></i> <span class="text-slate-400">場地：</span><span class="text-white"><?php echo htmlspecialchars($inv['venue_name']); ?></span></div>
                    <div><i class="fas fa-hourglass-half text-accent w-5"></i> <span class="text-slate-400">時長：</span><span class="text-white"><?php echo $inv['duration_hours']; ?> 小時</span></div>
                </div>
                <?php if ($inv['notes']): ?>
                <div class="mt-3 p-2 bg-slate-800/30 rounded text-xs text-slate-300">
                    <i class="fas fa-sticky-note mr-1 text-amber-400"></i><?php echo htmlspecialchars($inv['notes']); ?>
                </div>
                <?php endif; ?>
                <div class="mt-3 p-3 bg-slate-800/50 rounded-lg text-xs">
                    <div class="text-slate-400 mb-1">費用明細</div>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-2 text-white">
                        <span>教練費：<b><?php echo number_format($inv['calc_coach_fee']); ?></b></span>
                        <span>場地費：<b><?php echo number_format($inv['calc_venue_fee']); ?></b></span>
                        <span>燈光費：<b><?php echo number_format($inv['calc_light_fee']); ?></b></span>
                        <?php if ($inv['calc_peak'] > 0): ?>
                        <span>尖峰費：<b><?php echo number_format($inv['calc_peak']); ?></b></span>
                        <?php endif; ?>
                    </div>
                    <div class="mt-2 pt-2 border-t border-slate-700 text-accent font-bold">
                        合計扣除：<?php echo number_format($inv['calc_total']); ?> 點
                    </div>
                </div>
            </div>
            <div class="flex flex-col gap-2 w-full md:w-auto">
                <form method="POST" onsubmit="return confirm('確認接受此課程？將扣除 <?php echo number_format($inv['calc_total']); ?> 點');">
                    <input type="hidden" name="action" value="accept">
                    <input type="hidden" name="schedule_id" value="<?php echo $inv['id']; ?>">
                    <button type="submit" class="w-full px-6 py-2.5 rounded-lg bg-emerald-500 hover:bg-emerald-600 text-white font-bold text-sm disabled:opacity-40 disabled:cursor-not-allowed" 
                            <?php echo $current_credits < $inv['calc_total'] ? 'disabled' : ''; ?>>
                        <i class="fas fa-check mr-1"></i>同意
                    </button>
                </form>
                <button type="button" @click="showDecline = !showDecline" class="px-6 py-2.5 rounded-lg bg-red-500/20 hover:bg-red-500/30 text-red-400 font-bold text-sm">
                    <i class="fas fa-times mr-1"></i>婉拒
                </button>
                <?php if ($current_credits < $inv['calc_total']): ?>
                <div class="text-xs text-red-400 text-center">點數不足</div>
                <?php endif; ?>
            </div>
        </div>

        <div x-show="showDecline" x-transition class="mt-4 p-4 bg-red-500/5 border border-red-500/20 rounded-lg">
            <form method="POST">
                <input type="hidden" name="action" value="decline">
                <input type="hidden" name="schedule_id" value="<?php echo $inv['id']; ?>">
                <label class="block text-sm text-slate-300 mb-2">婉拒原因（選填）</label>
                <textarea name="reason" x-model="reason" rows="2" class="w-full bg-slate-900 border border-slate-700 rounded-lg px-3 py-2 text-white text-sm" placeholder="例：時間有事無法參加"></textarea>
                <div class="flex gap-2 mt-3">
                    <button type="submit" class="px-4 py-2 rounded-lg bg-red-500 hover:bg-red-600 text-white text-sm font-bold">確認婉拒</button>
                    <button type="button" @click="showDecline = false" class="px-4 py-2 rounded-lg bg-slate-700 text-slate-300 text-sm">取消</button>
                </div>
            </form>
        </div>
    </div>
    <?php endforeach; ?>

    <?php endif; ?>
</div>

<?php require_once '../includes/footer.php'; ?>
