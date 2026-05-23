<?php
require_once '../config.php';
requireRole('coach');

$coach_id = $_SESSION['user_id'];
$message = $_SESSION['invite_message'] ?? '';
$error = $_SESSION['invite_error'] ?? '';
unset($_SESSION['invite_message'], $_SESSION['invite_error']);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        // 建立邀請（可批次 / 每週重複）
        if ($action == 'create_invite') {
            $student_id = intval($_POST['student_id']);
            $venue_id = intval($_POST['venue_id']);
            $start_date = $_POST['start_date'];
            $start_time = $_POST['start_time'];
            $duration = floatval($_POST['duration']);
            $repeat_mode = $_POST['repeat_mode'] ?? 'once'; // once / weekly
            $repeat_weeks = intval($_POST['repeat_weeks'] ?? 1);
            $note = trim($_POST['note'] ?? '');

            if (!$student_id || !$venue_id || !$start_date || !$start_time || $duration < 0.5) {
                throw new Exception('資料不完整');
            }

            // 驗證學員存在
            $stu = $pdo->prepare("SELECT id, name FROM users WHERE id = ? AND role = 'student' AND is_active = 1");
            $stu->execute([$student_id]);
            $student = $stu->fetch();
            if (!$student) throw new Exception('學員不存在或已停用');

            $pdo->beginTransaction();
            $group_id = substr(md5(uniqid('', true)), 0, 16);
            $created_count = 0;
            $total_iterations = ($repeat_mode == 'weekly') ? max(1, $repeat_weeks) : 1;

            for ($i = 0; $i < $total_iterations; $i++) {
                $date_offset = $i * 7; // 每週加 7 天
                $this_date = date('Y-m-d', strtotime("$start_date +$date_offset days"));
                $start_dt = "$this_date $start_time:00";
                $end_dt = date('Y-m-d H:i:s', strtotime($start_dt) + ($duration * 3600));

                $pdo->prepare("INSERT INTO schedules (coach_id, venue_id, invited_student_id, start_time, end_time, duration_hours, status, notes, recurring_group_id) VALUES (?, ?, ?, ?, ?, ?, 'invited', ?, ?)")
                    ->execute([$coach_id, $venue_id, $student_id, $start_dt, $end_dt, $duration, $note ?: null, $total_iterations > 1 ? $group_id : null]);
                $created_count++;
            }

            $pdo->commit();

            // 通知學員
            $coach_name = $_SESSION['name'] ?? '教練';
            sendNotification($student_id, 'system', "教練邀請您預約課程",
                "{$coach_name} 教練為您安排了 {$created_count} 堂課，請至「教練邀請」確認同意。",
                '/student/booking.php?tab=invites');

            $_SESSION['invite_message'] = "已發送 {$created_count} 筆邀請給學員 {$student['name']}";
            header('Location: invite.php');
            exit;
        }

        // 撤回邀請
        elseif ($action == 'withdraw') {
            $schedule_id = intval($_POST['schedule_id']);
            $pdo->prepare("DELETE FROM schedules WHERE id = ? AND coach_id = ? AND status = 'invited'")->execute([$schedule_id, $coach_id]);
            $_SESSION['invite_message'] = '邀請已撤回';
            header('Location: invite.php');
            exit;
        }

        // 批次撤回同群組
        elseif ($action == 'withdraw_group') {
            $group_id = $_POST['group_id'] ?? '';
            if ($group_id) {
                $pdo->prepare("DELETE FROM schedules WHERE coach_id = ? AND recurring_group_id = ? AND status = 'invited'")->execute([$coach_id, $group_id]);
                $_SESSION['invite_message'] = '整組邀請已撤回';
            }
            header('Location: invite.php');
            exit;
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['invite_error'] = '操作失敗: ' . $e->getMessage();
        header('Location: invite.php');
        exit;
    }
}

// 讀取我的學員（曾經預約過此教練的學員）
$students = $pdo->prepare("
    SELECT DISTINCT u.id, u.name, u.nickname, u.phone
    FROM users u
    JOIN bookings b ON u.id = b.student_id
    JOIN schedules s ON b.schedule_id = s.id
    WHERE s.coach_id = ? AND u.role = 'student' AND u.is_active = 1
    ORDER BY u.name
");
$students->execute([$coach_id]);
$my_students = $students->fetchAll();

// 若沒有歷史學員，列出所有啟用的學員
if (empty($my_students)) {
    $my_students = $pdo->query("SELECT id, name, nickname, phone FROM users WHERE role = 'student' AND is_active = 1 ORDER BY name")->fetchAll();
}

$venues = $pdo->query("SELECT * FROM venues WHERE is_active = 1 ORDER BY region, name")->fetchAll();

// 讀取我發出的邀請
$stmt = $pdo->prepare("
    SELECT s.*, u.name as student_name, u.nickname as student_nickname, v.name as venue_name
    FROM schedules s
    JOIN users u ON s.invited_student_id = u.id
    JOIN venues v ON s.venue_id = v.id
    WHERE s.coach_id = ? AND s.status = 'invited' AND s.start_time >= CURDATE()
    ORDER BY s.start_time ASC
");
$stmt->execute([$coach_id]);
$pending_invites = $stmt->fetchAll();

// 群組化
$invite_groups = [];
$standalone_invites = [];
foreach ($pending_invites as $inv) {
    if ($inv['recurring_group_id']) {
        $invite_groups[$inv['recurring_group_id']][] = $inv;
    } else {
        $standalone_invites[] = $inv;
    }
}

require_once '../includes/header.php';
?>

<div class="container py-12">
    <div class="mb-8 flex justify-between items-center flex-wrap gap-4">
        <div>
            <h1 class="text-3xl font-bold text-white">邀請學員預約</h1>
            <p class="text-slate-400 mt-2">為特定學員安排課程，學員同意後即完成預約</p>
        </div>
        <a href="schedule.php" class="px-4 py-2 rounded-lg bg-slate-700 hover:bg-slate-600 text-white text-sm">
            <i class="fas fa-arrow-left mr-2"></i>返回排程管理
        </a>
    </div>

    <?php if ($message): ?>
    <div class="mb-6 p-4 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-400"><i class="fas fa-check-circle mr-2"></i><?php echo htmlspecialchars($message); ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
    <div class="mb-6 p-4 rounded-xl bg-red-500/10 border border-red-500/20 text-red-400"><i class="fas fa-exclamation-circle mr-2"></i><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <!-- 建立邀請表單 -->
    <div class="glass-card p-6 mb-8" x-data="{ repeat: 'once' }">
        <h2 class="text-xl font-bold text-white mb-4"><i class="fas fa-paper-plane text-accent mr-2"></i>新增邀請</h2>
        <form method="POST" class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <input type="hidden" name="action" value="create_invite">
            
            <div>
                <label class="block text-xs font-bold text-slate-400 mb-1 uppercase">學員 *</label>
                <select name="student_id" required class="w-full bg-slate-900 border border-slate-700 rounded-lg py-2 px-3 text-white">
                    <option value="">選擇學員</option>
                    <?php foreach ($my_students as $s): ?>
                    <option value="<?php echo $s['id']; ?>">
                        <?php echo htmlspecialchars($s['name']); ?>
                        <?php if ($s['nickname']) echo ' (' . htmlspecialchars($s['nickname']) . ')'; ?>
                        <?php if ($s['phone']) echo ' - ' . htmlspecialchars($s['phone']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-400 mb-1 uppercase">場地 *</label>
                <select name="venue_id" required class="w-full bg-slate-900 border border-slate-700 rounded-lg py-2 px-3 text-white">
                    <option value="">選擇場地</option>
                    <?php foreach ($venues as $v): ?>
                    <option value="<?php echo $v['id']; ?>"><?php echo htmlspecialchars($v['region'] . ' - ' . $v['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-400 mb-1 uppercase">開始日期 *</label>
                <input type="date" name="start_date" required min="<?php echo date('Y-m-d'); ?>" 
                       class="w-full bg-slate-900 border border-slate-700 rounded-lg py-2 px-3 text-white">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-400 mb-1 uppercase">開始時間 *</label>
                <select name="start_time" required class="w-full bg-slate-900 border border-slate-700 rounded-lg py-2 px-3 text-white">
                    <?php for ($h = 6; $h < 22; $h++): for ($m = 0; $m < 60; $m += 30): $t = sprintf('%02d:%02d', $h, $m); ?>
                    <option value="<?php echo $t; ?>"><?php echo $t; ?></option>
                    <?php endfor; endfor; ?>
                </select>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-400 mb-1 uppercase">課程時長（小時）*</label>
                <select name="duration" required class="w-full bg-slate-900 border border-slate-700 rounded-lg py-2 px-3 text-white">
                    <option value="1">1 小時</option>
                    <option value="1.5">1.5 小時</option>
                    <option value="2" selected>2 小時</option>
                    <option value="2.5">2.5 小時</option>
                    <option value="3">3 小時</option>
                </select>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-400 mb-1 uppercase">重複模式</label>
                <select name="repeat_mode" x-model="repeat" class="w-full bg-slate-900 border border-slate-700 rounded-lg py-2 px-3 text-white">
                    <option value="once">單次邀請</option>
                    <option value="weekly">每週重複</option>
                </select>
            </div>

            <div x-show="repeat === 'weekly'" class="md:col-span-2">
                <label class="block text-xs font-bold text-slate-400 mb-1 uppercase">重複週數（含起始那週）</label>
                <input type="number" name="repeat_weeks" min="2" max="52" value="4" 
                       class="w-full bg-slate-900 border border-slate-700 rounded-lg py-2 px-3 text-white">
                <p class="text-xs text-slate-500 mt-1">系統會自動為每週同一天同一時段建立邀請。例：起始 10/5、重複 4 週 → 建立 10/5、10/12、10/19、10/26 共 4 筆</p>
            </div>

            <div class="md:col-span-2">
                <label class="block text-xs font-bold text-slate-400 mb-1 uppercase">備註（選填）</label>
                <input type="text" name="note" class="w-full bg-slate-900 border border-slate-700 rounded-lg py-2 px-3 text-white" placeholder="例：基礎技術訓練">
            </div>

            <div class="md:col-span-2 flex justify-end gap-3">
                <button type="submit" class="px-6 py-2.5 rounded-lg bg-accent hover:bg-emerald-600 text-white font-bold transition-all">
                    <i class="fas fa-paper-plane mr-2"></i>發送邀請
                </button>
            </div>
        </form>
    </div>

    <!-- 已發出的邀請 -->
    <div class="glass-card p-6">
        <h2 class="text-xl font-bold text-white mb-4"><i class="fas fa-clock text-amber-400 mr-2"></i>待學員同意的邀請 (<?php echo count($pending_invites); ?>)</h2>
        
        <?php if (empty($pending_invites)): ?>
        <div class="text-center text-slate-500 py-8">
            <i class="fas fa-inbox text-4xl mb-3"></i>
            <p>目前沒有待處理的邀請</p>
        </div>
        <?php else: ?>

        <!-- 重複邀請群組 -->
        <?php foreach ($invite_groups as $gid => $group): 
            $first = $group[0];
            $wk = ['日','一','二','三','四','五','六'];
        ?>
        <div class="mb-4 p-4 bg-blue-500/5 border border-blue-500/20 rounded-xl">
            <div class="flex justify-between items-start mb-3 gap-3 flex-wrap">
                <div>
                    <div class="flex items-center gap-2 mb-2">
                        <span class="px-2 py-1 rounded text-xs font-bold bg-blue-500/20 text-blue-400"><i class="fas fa-sync-alt mr-1"></i>重複邀請組 (<?php echo count($group); ?> 堂)</span>
                        <span class="text-white font-bold"><?php echo htmlspecialchars($first['student_nickname'] ?: $first['student_name']); ?></span>
                        <span class="text-slate-400 text-sm">@ <?php echo htmlspecialchars($first['venue_name']); ?></span>
                    </div>
                    <div class="text-xs text-slate-400">
                        每週 <?php echo $wk[date('w', strtotime($first['start_time']))]; ?>
                        <?php echo date('H:i', strtotime($first['start_time'])); ?>-<?php echo date('H:i', strtotime($first['end_time'])); ?>
                        （<?php echo $first['duration_hours']; ?> 小時）
                    </div>
                </div>
                <form method="POST" onsubmit="return confirm('撤回整組 <?php echo count($group); ?> 筆邀請？');">
                    <input type="hidden" name="action" value="withdraw_group">
                    <input type="hidden" name="group_id" value="<?php echo $gid; ?>">
                    <button type="submit" class="px-3 py-1.5 rounded bg-red-500/20 hover:bg-red-500/30 text-red-400 text-xs font-bold">
                        <i class="fas fa-times mr-1"></i>撤回整組
                    </button>
                </form>
            </div>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-2 text-xs">
                <?php foreach ($group as $inv): ?>
                <div class="p-2 bg-slate-800/50 rounded text-slate-300">
                    <?php echo date('m/d', strtotime($inv['start_time'])); ?> (<?php echo $wk[date('w', strtotime($inv['start_time']))]; ?>)
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; ?>

        <!-- 單次邀請 -->
        <?php if (!empty($standalone_invites)): ?>
        <div class="space-y-2">
            <?php foreach ($standalone_invites as $inv): 
                $wk = ['日','一','二','三','四','五','六'];
            ?>
            <div class="flex items-center justify-between p-3 bg-slate-800/30 rounded-lg gap-3 flex-wrap">
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2 text-sm flex-wrap">
                        <span class="text-white font-bold"><?php echo htmlspecialchars($inv['student_nickname'] ?: $inv['student_name']); ?></span>
                        <span class="text-slate-400">|</span>
                        <span class="text-slate-300"><?php echo date('m/d', strtotime($inv['start_time'])); ?> (<?php echo $wk[date('w', strtotime($inv['start_time']))]; ?>) <?php echo date('H:i', strtotime($inv['start_time'])); ?>-<?php echo date('H:i', strtotime($inv['end_time'])); ?></span>
                        <span class="text-slate-400">|</span>
                        <span class="text-slate-300"><?php echo htmlspecialchars($inv['venue_name']); ?></span>
                    </div>
                    <?php if ($inv['notes']): ?>
                    <div class="text-xs text-slate-500 mt-1"><?php echo htmlspecialchars($inv['notes']); ?></div>
                    <?php endif; ?>
                </div>
                <form method="POST" onsubmit="return confirm('撤回此邀請？');">
                    <input type="hidden" name="action" value="withdraw">
                    <input type="hidden" name="schedule_id" value="<?php echo $inv['id']; ?>">
                    <button type="submit" class="px-3 py-1.5 rounded bg-red-500/20 hover:bg-red-500/30 text-red-400 text-xs font-bold">
                        <i class="fas fa-times"></i>
                    </button>
                </form>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php endif; ?>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
