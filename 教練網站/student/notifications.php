<?php
require_once '../config.php';
requireRole('student');

// 標記已讀
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'mark_read' && isset($_POST['notification_id'])) {
        $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?")
            ->execute([intval($_POST['notification_id']), $_SESSION['user_id']]);
    } elseif ($_POST['action'] === 'mark_all_read') {
        $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0")
            ->execute([$_SESSION['user_id']]);
    }
    header('Location: notifications.php');
    exit;
}

require_once '../includes/header.php';

$notifications = function_exists('getRecentNotifications') ? getRecentNotifications($_SESSION['user_id'], 50) : [];
$unread_count = function_exists('getUnreadNotificationCount') ? getUnreadNotificationCount($_SESSION['user_id']) : 0;
?>

<div class="container py-12 max-w-3xl">
    <div class="flex items-center justify-between mb-8">
        <div>
            <h1 class="text-3xl font-bold text-white">通知中心</h1>
            <p class="text-slate-400 mt-1">
                <?php if ($unread_count > 0): ?>
                您有 <span class="text-accent font-bold"><?php echo $unread_count; ?></span> 則未讀通知
                <?php else: ?>
                所有通知都已閱讀
                <?php endif; ?>
            </p>
        </div>
        <?php if ($unread_count > 0): ?>
        <form method="POST">
            <input type="hidden" name="action" value="mark_all_read">
            <button type="submit" class="px-4 py-2 rounded-xl bg-accent/10 text-accent text-sm font-bold hover:bg-accent/20 transition-colors">
                <i class="fas fa-check-double mr-1"></i>全部已讀
            </button>
        </form>
        <?php endif; ?>
    </div>

    <?php if (empty($notifications)): ?>
    <div class="glass-card p-16 text-center">
        <i class="fas fa-bell-slash text-4xl text-slate-600 mb-4"></i>
        <p class="text-slate-500">目前沒有通知</p>
    </div>
    <?php else: ?>
    <div class="space-y-3">
        <?php foreach ($notifications as $n): 
            $type_icons = [
                'booking_cancelled' => 'fas fa-times-circle text-red-400',
                'booking_rejected' => 'fas fa-ban text-red-400',
                'booking_confirmed' => 'fas fa-check-circle text-emerald-400',
                'system' => 'fas fa-info-circle text-blue-400',
            ];
            $icon = $type_icons[$n['type']] ?? 'fas fa-bell text-slate-400';
            $is_unread = !$n['is_read'];
        ?>
        <div class="glass-card p-0 overflow-hidden <?php echo $is_unread ? 'border-accent/30 bg-accent/5' : ''; ?>">
            <div class="flex items-start gap-4 p-4">
                <div class="w-10 h-10 rounded-xl <?php echo $is_unread ? 'bg-accent/20' : 'bg-slate-800'; ?> flex items-center justify-center flex-shrink-0 mt-0.5">
                    <i class="<?php echo $icon; ?>"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2 mb-1">
                        <span class="font-bold text-white text-sm"><?php echo htmlspecialchars($n['title']); ?></span>
                        <?php if ($is_unread): ?>
                        <span class="w-2 h-2 rounded-full bg-accent flex-shrink-0"></span>
                        <?php endif; ?>
                    </div>
                    <p class="text-slate-400 text-sm leading-relaxed"><?php echo htmlspecialchars($n['message']); ?></p>
                    <div class="flex items-center gap-3 mt-2">
                        <span class="text-xs text-slate-500">
                            <i class="fas fa-clock mr-1"></i><?php echo date('Y/m/d H:i', strtotime($n['created_at'])); ?>
                        </span>
                        <?php if ($n['link']): ?>
                        <a href="<?php echo htmlspecialchars($n['link']); ?>" class="text-xs text-accent hover:underline">查看詳情 →</a>
                        <?php endif; ?>
                        <?php if ($is_unread): ?>
                        <form method="POST" class="inline">
                            <input type="hidden" name="action" value="mark_read">
                            <input type="hidden" name="notification_id" value="<?php echo $n['id']; ?>">
                            <button type="submit" class="text-xs text-slate-500 hover:text-slate-300 transition-colors">標記已讀</button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<?php require_once '../includes/footer.php'; ?>
