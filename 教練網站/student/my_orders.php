<?php
require_once '../config.php';
requireRole('student');
require_once '../includes/header.php';

$user_id = $_SESSION['user_id'];

// 處理匯款後五碼回報
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['order_id'])) {
    $order_id = intval($_POST['order_id']);
    $note = trim($_POST['transfer_note']);
    if (!empty($note)) {
        $pdo->prepare("UPDATE orders SET transfer_note = ?, payment_status = 'paid', updated_at = NOW() WHERE id = ? AND user_id = ?")->execute([$note, $order_id, $_SESSION['user_id']]);
        $message = '已回報匯款資訊，等待管理員審核。';
    }
}

// 取得學員資料
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

// 篩選參數
$filter_type = isset($_GET['type']) ? $_GET['type'] : '';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 15;
$offset = ($page - 1) * $per_page;

// 查詢所有交易紀錄（預約扣款 + 補單扣款 + 取消退款 + 儲值購買）
$sql = "
    SELECT 
        CASE WHEN b.admin_note LIKE '%【補單】%' THEN 'manual_booking' ELSE 'booking' END as tx_type,
        b.id as ref_id,
        b.credits_deducted as amount,
        b.status,
        b.booked_at as created_at,
        CASE WHEN b.admin_note LIKE '%【補單】%' THEN '補單扣款' ELSE '預約課程' END as description,
        u.name as coach_name,
        v.name as venue_name,
        s.start_time,
        s.end_time,
        b.cancel_reason,
        b.cancelled_at,
        b.cancelled_by
    FROM bookings b
    JOIN schedules s ON b.schedule_id = s.id
    JOIN users u ON s.coach_id = u.id
    JOIN venues v ON s.venue_id = v.id
    WHERE b.student_id = ?
    
    UNION ALL
    
    SELECT 
        'cancel' as tx_type,
        b.id as ref_id,
        b.credits_deducted as amount,
        'cancelled' as status,
        b.cancelled_at as created_at,
        '取消預約（退款）' as description,
        u.name as coach_name,
        v.name as venue_name,
        s.start_time,
        s.end_time,
        b.cancel_reason,
        b.cancelled_at,
        b.cancelled_by
    FROM bookings b
    JOIN schedules s ON b.schedule_id = s.id
    JOIN users u ON s.coach_id = u.id
    JOIN venues v ON s.venue_id = v.id
    WHERE b.student_id = ? AND b.status = 'cancelled' AND b.cancelled_by = 'student'
    
    UNION ALL
    
    SELECT 
        'purchase' as tx_type,
        o.id as ref_id,
        p.credit_amount as amount,
        o.payment_status as status,
        o.created_at,
        CONCAT('購買 ', p.name, ' +', p.credit_amount, ' 點') as description,
        NULL as coach_name,
        NULL as venue_name,
        NULL as start_time,
        NULL as end_time,
        NULL as cancel_reason,
        NULL as cancelled_at,
        NULL as cancelled_by
    FROM orders o
    JOIN packages p ON o.package_id = p.id
    WHERE o.user_id = ?
    
    UNION ALL
    
    SELECT 
        'manual_charge' as tx_type,
        mc.id as ref_id,
        mc.amount,
        'completed' as status,
        mc.created_at,
        CONCAT('補單扣款：', mc.reason) as description,
        NULL as coach_name,
        NULL as venue_name,
        NULL as start_time,
        NULL as end_time,
        mc.description as cancel_reason,
        NULL as cancelled_at,
        NULL as cancelled_by
    FROM manual_charges mc
    WHERE mc.student_id = ?
    
    ORDER BY created_at DESC
    LIMIT ? OFFSET ?
";

$params = [$user_id, $user_id, $user_id, $user_id, $per_page, $offset];

// 如果篩選了特定類型，需要調整 SQL
if ($filter_type) {
    if ($filter_type == 'booking') {
        $sql = "
            SELECT 
                CASE WHEN b.admin_note LIKE '%【補單】%' THEN 'manual_booking' ELSE 'booking' END as tx_type,
                b.id as ref_id,
                b.credits_deducted as amount,
                b.status,
                b.booked_at as created_at,
                CASE WHEN b.admin_note LIKE '%【補單】%' THEN '補單扣款' ELSE '預約課程' END as description,
                u.name as coach_name,
                v.name as venue_name,
                s.start_time,
                s.end_time,
                b.cancel_reason,
                b.cancelled_at,
                b.cancelled_by
            FROM bookings b
            JOIN schedules s ON b.schedule_id = s.id
            JOIN users u ON s.coach_id = u.id
            JOIN venues v ON s.venue_id = v.id
            WHERE b.student_id = ? AND (b.admin_note IS NULL OR b.admin_note NOT LIKE '%【補單】%')
            ORDER BY b.booked_at DESC
            LIMIT ? OFFSET ?
        ";
        $params = [$user_id, $per_page, $offset];
    } elseif ($filter_type == 'manual_booking') {
        $sql = "
            SELECT 
                'manual_booking' as tx_type,
                b.id as ref_id,
                b.credits_deducted as amount,
                b.status,
                b.booked_at as created_at,
                '補單扣款' as description,
                u.name as coach_name,
                v.name as venue_name,
                s.start_time,
                s.end_time,
                b.cancel_reason,
                b.cancelled_at,
                b.cancelled_by
            FROM bookings b
            JOIN schedules s ON b.schedule_id = s.id
            JOIN users u ON s.coach_id = u.id
            JOIN venues v ON s.venue_id = v.id
            WHERE b.student_id = ? AND b.admin_note LIKE '%【補單】%'
            
            UNION ALL
            
            SELECT 
                'manual_charge' as tx_type,
                mc.id as ref_id,
                mc.amount,
                'completed' as status,
                mc.created_at,
                CONCAT('補單扣款：', mc.reason) as description,
                NULL as coach_name,
                NULL as venue_name,
                NULL as start_time,
                NULL as end_time,
                mc.description as cancel_reason,
                NULL as cancelled_at,
                NULL as cancelled_by
            FROM manual_charges mc
            WHERE mc.student_id = ?
            
            ORDER BY created_at DESC
            LIMIT ? OFFSET ?
        ";
        $params = [$user_id, $user_id, $per_page, $offset];
    } elseif ($filter_type == 'cancel') {
        $sql = "
            SELECT 
                'cancel' as tx_type,
                b.id as ref_id,
                b.credits_deducted as amount,
                'cancelled' as status,
                b.cancelled_at as created_at,
                '取消預約（退款）' as description,
                u.name as coach_name,
                v.name as venue_name,
                s.start_time,
                s.end_time,
                b.cancel_reason,
                b.cancelled_at,
                b.cancelled_by
            FROM bookings b
            JOIN schedules s ON b.schedule_id = s.id
            JOIN users u ON s.coach_id = u.id
            JOIN venues v ON s.venue_id = v.id
            WHERE b.student_id = ? AND b.status = 'cancelled' AND b.cancelled_by = 'student'
            ORDER BY b.cancelled_at DESC
            LIMIT ? OFFSET ?
        ";
        $params = [$user_id, $per_page, $offset];
    } elseif ($filter_type == 'purchase') {
        $sql = "
            SELECT 
                'purchase' as tx_type,
                o.id as ref_id,
                p.credit_amount as amount,
                o.payment_status as status,
                o.created_at,
                CONCAT('購買 ', p.name, ' +', p.credit_amount, ' 點') as description,
                NULL as coach_name,
                NULL as venue_name,
                NULL as start_time,
                NULL as end_time,
                NULL as cancel_reason,
                NULL as cancelled_at,
                NULL as cancelled_by
            FROM orders o
            JOIN packages p ON o.package_id = p.id
            WHERE o.user_id = ?
            ORDER BY o.created_at DESC
            LIMIT ? OFFSET ?
        ";
        $params = [$user_id, $per_page, $offset];
    } elseif ($filter_type == 'manual_charge') {
        $sql = "
            SELECT 
                'manual_charge' as tx_type,
                mc.id as ref_id,
                mc.amount,
                'completed' as status,
                mc.created_at,
                CONCAT('補單扣款：', mc.reason) as description,
                NULL as coach_name,
                NULL as venue_name,
                NULL as start_time,
                NULL as end_time,
                mc.description as cancel_reason,
                NULL as cancelled_at,
                NULL as cancelled_by
            FROM manual_charges mc
            WHERE mc.student_id = ?
            ORDER BY mc.created_at DESC
            LIMIT ? OFFSET ?
        ";
        $params = [$user_id, $per_page, $offset];
    }
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$transactions = $stmt->fetchAll();

// 計算總筆數
$count_sql = "
    SELECT COUNT(*) FROM (
        SELECT b.id FROM bookings b WHERE b.student_id = ?
        UNION ALL
        SELECT b.id FROM bookings b WHERE b.student_id = ? AND b.status = 'cancelled' AND b.cancelled_by = 'student'
        UNION ALL
        SELECT o.id FROM orders o WHERE o.user_id = ?
        UNION ALL
        SELECT mc.id FROM manual_charges mc WHERE mc.student_id = ?
    ) as t
";
$count_stmt = $pdo->prepare($count_sql);
$count_stmt->execute([$user_id, $user_id, $user_id, $user_id]);
$total_records = $count_stmt->fetchColumn();
$total_pages = ceil($total_records / $per_page);

// 統計各類型數量
$stats = $pdo->prepare("
    SELECT 
        (SELECT COUNT(*) FROM bookings WHERE student_id = ? AND (admin_note IS NULL OR admin_note NOT LIKE '%【補單】%')) as booking_count,
        (SELECT COUNT(*) FROM bookings WHERE student_id = ? AND admin_note LIKE '%【補單】%') as manual_booking_count,
        (SELECT COUNT(*) FROM bookings WHERE student_id = ? AND status = 'cancelled' AND cancelled_by = 'student') as cancel_count,
        (SELECT COUNT(*) FROM orders WHERE user_id = ?) as purchase_count,
        (SELECT COUNT(*) FROM manual_charges WHERE student_id = ?) as manual_charge_count
");
$stats->execute([$user_id, $user_id, $user_id, $user_id, $user_id]);
$stat = $stats->fetch();

// 類型標籤
$type_labels = [
    'booking' => ['label' => '預約扣款', 'class' => 'bg-amber-500/20 text-amber-400', 'icon' => 'fa-calendar-check'],
    'manual_booking' => ['label' => '補單扣款', 'class' => 'bg-orange-500/20 text-orange-400', 'icon' => 'fa-file-alt'],
    'cancel' => ['label' => '取消退款', 'class' => 'bg-green-500/20 text-green-400', 'icon' => 'fa-undo'],
    'purchase' => ['label' => '點數儲值', 'class' => 'bg-blue-500/20 text-blue-400', 'icon' => 'fa-plus-circle'],
    'manual_charge' => ['label' => '補單扣款', 'class' => 'bg-red-500/20 text-red-400', 'icon' => 'fa-file-invoice'],
];

$page_title = '交易紀錄';
?>

<div class="container py-12">
    <?php if (isset($message)): ?>
    <div class="mb-6 p-4 rounded-xl bg-green-500/10 border border-green-500/20 text-green-400">
        <i class="fas fa-check-circle mr-2"></i><?php echo htmlspecialchars($message); ?>
    </div>
    <?php endif; ?>
    
    <!-- Header -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-8 gap-4">
        <div>
            <h1 class="text-3xl font-bold text-white">交易紀錄</h1>
            <p class="text-slate-400 mt-2">查看您的點數變動歷史：預約、取消、儲值</p>
        </div>
        <div class="flex items-center gap-4">
            <div class="bg-gradient-to-r from-slate-800 to-slate-900 px-6 py-3 rounded-xl border border-white/10 flex items-center gap-3 shadow-lg">
                <span class="text-slate-400 text-sm">目前點數</span>
                <span class="text-3xl font-bold text-accent"><?php echo number_format($user['credits']); ?></span>
                <span class="text-slate-500 text-xs self-end mb-1">點</span>
            </div>
        </div>
    </div>

    <!-- 統計卡片 -->
    <div class="grid grid-cols-2 md:grid-cols-6 gap-4 mb-8">
        <a href="?type=" class="glass-card p-4 text-center hover:border-white/20 transition-all <?php echo !$filter_type ? 'border-accent/50' : ''; ?>">
            <div class="text-3xl font-bold text-white"><?php echo $stat['booking_count'] + $stat['manual_booking_count'] + $stat['cancel_count'] + $stat['purchase_count'] + $stat['manual_charge_count']; ?></div>
            <div class="text-slate-400 text-sm">全部紀錄</div>
        </a>
        <a href="?type=booking" class="glass-card p-4 text-center hover:border-white/20 transition-all <?php echo $filter_type == 'booking' ? 'border-amber-500/50' : ''; ?>">
            <div class="text-3xl font-bold text-amber-400"><?php echo $stat['booking_count']; ?></div>
            <div class="text-slate-400 text-sm">預約扣款</div>
        </a>
        <a href="?type=manual_booking" class="glass-card p-4 text-center hover:border-white/20 transition-all <?php echo $filter_type == 'manual_booking' ? 'border-orange-500/50' : ''; ?>">
            <div class="text-3xl font-bold text-orange-400"><?php echo $stat['manual_booking_count'] + $stat['manual_charge_count']; ?></div>
            <div class="text-slate-400 text-sm">補單扣款</div>
        </a>
        <a href="?type=cancel" class="glass-card p-4 text-center hover:border-white/20 transition-all <?php echo $filter_type == 'cancel' ? 'border-green-500/50' : ''; ?>">
            <div class="text-3xl font-bold text-green-400"><?php echo $stat['cancel_count']; ?></div>
            <div class="text-slate-400 text-sm">取消退款</div>
        </a>
        <a href="?type=purchase" class="glass-card p-4 text-center hover:border-white/20 transition-all <?php echo $filter_type == 'purchase' ? 'border-blue-500/50' : ''; ?>">
            <div class="text-3xl font-bold text-blue-400"><?php echo $stat['purchase_count']; ?></div>
            <div class="text-slate-400 text-sm">點數儲值</div>
        </a>
    </div>

    <!-- 交易列表 -->
    <div class="glass-card overflow-hidden p-0">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="hidden md:table-header-group">
                    <tr class="text-xs font-bold text-slate-500 uppercase tracking-wider border-b border-white/5 bg-slate-900/30">
                        <th class="p-5">類型</th>
                        <th class="p-5">詳情</th>
                        <th class="p-5">點數變動</th>
                        <th class="p-5">狀態</th>
                        <th class="p-5">日期</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-white/5 md:divide-none">
                    <?php if (empty($transactions)): ?>
                    <tr>
                        <td colspan="5" class="p-12 text-center text-slate-500">
                            <i class="fas fa-receipt text-4xl mb-4"></i>
                            <p>尚無交易紀錄</p>
                        </td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($transactions as $tx): 
                        $type_info = $type_labels[$tx['tx_type']] ?? ['label' => '其他', 'class' => 'bg-slate-500/20 text-slate-400', 'icon' => 'fa-circle'];
                        // 取消退款和儲值是正數（加點），預約扣款和補單扣款是負數（扣點）
                        $is_positive = in_array($tx['tx_type'], ['cancel', 'purchase']);
                    ?>
                    <tr class="hover:bg-white/5 transition-colors group flex flex-col md:table-row p-4 md:p-0 border-b border-white/5 md:border-none">
                        
                        <!-- 類型 -->
                        <td class="p-2 md:p-5 flex justify-between md:table-cell">
                            <span class="text-slate-500 text-xs md:hidden">類型</span>
                            <span class="px-3 py-1 rounded-full text-xs font-bold <?php echo $type_info['class']; ?> flex items-center gap-1">
                                <i class="fas <?php echo $type_info['icon']; ?>"></i>
                                <?php echo $type_info['label']; ?>
                            </span>
                        </td>
                        
                        <!-- 詳情 -->
                        <td class="p-2 md:p-5 flex justify-between md:table-cell">
                            <span class="text-slate-500 text-xs md:hidden">詳情</span>
                            <div class="text-right md:text-left">
                                <div class="font-bold text-white"><?php echo htmlspecialchars($tx['description']); ?></div>
                                <?php if ($tx['coach_name']): ?>
                                <div class="text-xs text-slate-500">
                                    <i class="fas fa-user mr-1"></i><?php echo htmlspecialchars($tx['coach_name']); ?>
                                    <?php if ($tx['venue_name']): ?>
                                    <span class="mx-1">·</span><i class="fas fa-map-pin mr-1"></i><?php echo htmlspecialchars($tx['venue_name']); ?>
                                    <?php endif; ?>
                                </div>
                                <?php if ($tx['start_time']): ?>
                                <div class="text-xs text-slate-500 mt-1">
                                    <i class="fas fa-clock mr-1"></i>
                                    <?php echo date('Y/m/d H:i', strtotime($tx['start_time'])); ?> - <?php echo date('H:i', strtotime($tx['end_time'])); ?>
                                </div>
                                <?php endif; ?>
                                <?php endif; ?>
                                <?php if ($tx['cancel_reason']): ?>
                                <div class="text-xs text-slate-500 mt-1">
                                    <i class="fas fa-info-circle mr-1"></i>取消原因：<?php echo htmlspecialchars($tx['cancel_reason']); ?>
                                </div>
                                <?php endif; ?>
                            </div>
                        </td>
                        
                        <!-- 點數變動 -->
                        <td class="p-2 md:p-5 flex justify-between md:table-cell">
                            <span class="text-slate-500 text-xs md:hidden">點數變動</span>
                            <span class="font-bold <?php echo $is_positive ? 'text-green-400' : 'text-amber-400'; ?>">
                                <?php echo $is_positive ? '+' : '-'; ?><?php echo number_format($tx['amount'] ?? 0); ?> 點
                            </span>
                        </td>
                        
                        <!-- 狀態 -->
                        <td class="p-2 md:p-5 flex justify-between md:table-cell">
                            <span class="text-slate-500 text-xs md:hidden">狀態</span>
                            <?php if ($tx['tx_type'] == 'purchase'): ?>
                                <?php if ($tx['status'] == 'pending'): ?>
                                <form method="POST" class="flex gap-2 w-full md:w-auto justify-end">
                                    <input type="hidden" name="order_id" value="<?php echo $tx['ref_id']; ?>">
                                    <input type="text" name="transfer_note" placeholder="後5碼" required class="w-24 py-1 px-3 text-sm bg-slate-900 border border-slate-700 rounded">
                                    <button type="submit" class="px-3 py-1 bg-accent text-white text-xs font-bold rounded">回報</button>
                                </form>
                                <?php else: ?>
                                <?php 
                                $status_badges = [
                                    'pending' => 'bg-yellow-500/10 text-yellow-500',
                                    'paid' => 'bg-blue-500/10 text-blue-400',
                                    'verified' => 'bg-green-500/10 text-green-400',
                                    'cancelled' => 'bg-red-500/10 text-red-400',
                                ];
                                $status_labels = ['pending'=>'待付款','paid'=>'審核中','verified'=>'已完成','cancelled'=>'已取消'];
                                ?>
                                <span class="px-2 py-1 rounded-full text-xs font-bold <?php echo $status_badges[$tx['status']] ?? 'bg-slate-500/10 text-slate-400'; ?>">
                                    <?php echo $status_labels[$tx['status']] ?? $tx['status']; ?>
                                </span>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="px-2 py-1 rounded-full text-xs font-bold bg-slate-500/20 text-slate-400">
                                    已完成
                                </span>
                            <?php endif; ?>
                        </td>
                        
                        <!-- 日期 -->
                        <td class="p-2 md:p-5 flex justify-between md:table-cell">
                            <span class="text-slate-500 text-xs md:hidden">日期</span>
                            <span class="text-sm text-slate-500 font-mono">
                                <?php echo date('Y/m/d H:i', strtotime($tx['created_at'])); ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <!-- 分頁 -->
        <?php if ($total_pages > 1): ?>
        <div class="p-4 border-t border-white/5 flex justify-center">
            <div class="flex items-center gap-2">
                <?php if ($page > 1): ?>
                <a href="?type=<?php echo $filter_type; ?>&page=<?php echo $page - 1; ?>" class="px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-white transition-all">
                    <i class="fas fa-chevron-left"></i>
                </a>
                <?php endif; ?>
                
                <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                <a href="?type=<?php echo $filter_type; ?>&page=<?php echo $i; ?>" class="px-4 py-2 rounded-lg transition-all <?php echo $i == $page ? 'bg-accent text-white' : 'bg-slate-800 hover:bg-slate-700 text-white'; ?>">
                    <?php echo $i; ?>
                </a>
                <?php endfor; ?>
                
                <?php if ($page < $total_pages): ?>
                <a href="?type=<?php echo $filter_type; ?>&page=<?php echo $page + 1; ?>" class="px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-white transition-all">
                    <i class="fas fa-chevron-right"></i>
                </a>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
