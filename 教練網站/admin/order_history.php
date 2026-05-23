<?php
require_once '../config.php';
requireRole('admin');

$page_title = '訂單紀錄';

// 處理匯出
if (isset($_GET['export']) && $_GET['export'] == 'excel') {
    require_once '../includes/excel_export.php';
    
    $filter_status = isset($_GET['status']) ? $_GET['status'] : '';
    $filter_month = isset($_GET['month']) ? $_GET['month'] : '';
    $filter_search = isset($_GET['search']) ? trim($_GET['search']) : '';
    
    // 查詢訂單（與顯示相同的篩選條件）
    $sql = "
        SELECT o.*, 
               u.name as user_name, u.nickname as user_nickname, u.username, u.phone,
               p.name as package_name, p.credit_amount
        FROM orders o
        JOIN users u ON o.user_id = u.id
        JOIN packages p ON o.package_id = p.id
        WHERE 1=1
    ";
    $params = [];
    
    if ($filter_status) {
        $sql .= " AND o.payment_status = ?";
        $params[] = $filter_status;
    }
    if ($filter_month) {
        $sql .= " AND DATE_FORMAT(o.created_at, '%Y-%m') = ?";
        $params[] = $filter_month;
    }
    if ($filter_search) {
        $sql .= " AND (u.name LIKE ? OR u.nickname LIKE ? OR u.username LIKE ? OR o.transfer_note LIKE ?)";
        $params[] = "%$filter_search%";
        $params[] = "%$filter_search%";
        $params[] = "%$filter_search%";
        $params[] = "%$filter_search%";
    }
    
    $sql .= " ORDER BY o.created_at DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $orders = $stmt->fetchAll();
    
    // 準備匯出資料
    $fieldMap = [
        'id' => '訂單編號',
        'user_name' => '學員姓名',
        'username' => '帳號',
        'phone' => '電話',
        'package_name' => '購買方案',
        'credit_amount' => '點數',
        'original_amount' => '原價',
        'discount_amount' => '折扣',
        'amount' => '實付金額',
        'transfer_note' => '匯款後5碼',
        'payment_status' => '付款狀態',
        'created_at' => '訂單時間',
        'updated_at' => '更新時間',
    ];
    
    $statusMap = [
        'pending' => '待付款',
        'paid' => '待審核',
        'verified' => '已完成',
        'cancelled' => '已取消',
    ];
    
    $transformer = function($field, $value, $record) use ($statusMap) {
        if ($field == 'payment_status') {
            return $statusMap[$value] ?? $value;
        }
        if ($field == 'phone') {
            return excelText($value);
        }
        if (in_array($field, ['original_amount', 'discount_amount', 'amount'])) {
            return formatMoney($value);
        }
        if (in_array($field, ['created_at', 'updated_at'])) {
            return $value ? date('Y-m-d H:i', strtotime($value)) : '';
        }
        return $value;
    };
    
    $exportData = prepareExportData($orders, $fieldMap, $transformer);
    exportToExcel($exportData['data'], $exportData['headers'], '訂單紀錄');
}

require_once '../includes/admin_header.php';

$filter_status = isset($_GET['status']) ? $_GET['status'] : '';
$filter_month = isset($_GET['month']) ? $_GET['month'] : '';
$filter_search = isset($_GET['search']) ? trim($_GET['search']) : '';

// 查詢訂單
$sql = "
    SELECT o.*, 
           u.name as user_name, u.nickname as user_nickname, u.username, u.phone,
           p.name as package_name, p.credit_amount
    FROM orders o
    JOIN users u ON o.user_id = u.id
    JOIN packages p ON o.package_id = p.id
    WHERE 1=1
";
$params = [];

if ($filter_status) {
    $sql .= " AND o.payment_status = ?";
    $params[] = $filter_status;
}
if ($filter_month) {
    $sql .= " AND DATE_FORMAT(o.created_at, '%Y-%m') = ?";
    $params[] = $filter_month;
}
if ($filter_search) {
    $sql .= " AND (u.name LIKE ? OR u.nickname LIKE ? OR u.username LIKE ? OR o.transfer_note LIKE ?)";
    $params[] = "%$filter_search%";
    $params[] = "%$filter_search%";
    $params[] = "%$filter_search%";
    $params[] = "%$filter_search%";
}

$sql .= " ORDER BY o.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

// 統計
$stats = [
    'total' => count($orders),
    'pending' => count(array_filter($orders, fn($o) => $o['payment_status'] == 'pending')),
    'paid' => count(array_filter($orders, fn($o) => $o['payment_status'] == 'paid')),
    'verified' => count(array_filter($orders, fn($o) => $o['payment_status'] == 'verified')),
    'total_amount' => array_sum(array_column($orders, 'amount')),
];

// 月份選項
$months = [];
for ($i = 0; $i < 12; $i++) {
    $m = date('Y-m', strtotime("-$i months"));
    $months[$m] = date('Y年n月', strtotime("-$i months"));
}

$status_labels = $ORDER_STATUS_LABELS;
?>

<div class="container py-6 max-w-7xl mx-auto">
    <!-- 頂部工具列 -->
    <div class="flex flex-col lg:flex-row gap-4 mb-6">
        <!-- 左側：標題與統計 -->
        <div class="flex-1">
            <div class="flex items-center gap-4 mb-4">
                <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-blue-500 to-cyan-600 flex items-center justify-center shadow-lg shadow-blue-500/30">
                    <i class="fas fa-receipt text-2xl text-white"></i>
                </div>
                <div>
                    <h1 class="text-2xl font-black text-white">訂單紀錄</h1>
                    <p class="text-slate-400 text-sm">查看所有學員的購買訂單歷史</p>
                </div>
            </div>
            
            <!-- 快速統計 -->
            <div class="grid grid-cols-4 gap-2">
                <div class="bg-slate-800/50 rounded-xl p-3 border border-white/5 text-center">
                    <div class="text-2xl font-black text-white"><?php echo $stats['total']; ?></div>
                    <div class="text-[10px] text-slate-500 uppercase tracking-wider">總訂單</div>
                </div>
                <div class="bg-slate-800/50 rounded-xl p-3 border border-white/5 text-center">
                    <div class="text-2xl font-black text-yellow-400"><?php echo $stats['pending']; ?></div>
                    <div class="text-[10px] text-slate-500 uppercase tracking-wider">待付款</div>
                </div>
                <div class="bg-slate-800/50 rounded-xl p-3 border border-white/5 text-center">
                    <div class="text-2xl font-black text-amber-400"><?php echo $stats['paid']; ?></div>
                    <div class="text-[10px] text-slate-500 uppercase tracking-wider">待審核</div>
                </div>
                <div class="bg-slate-800/50 rounded-xl p-3 border border-white/5 text-center">
                    <div class="text-2xl font-black text-green-400"><?php echo $stats['verified']; ?></div>
                    <div class="text-[10px] text-slate-500 uppercase tracking-wider">已完成</div>
                </div>
            </div>
        </div>
        
        <!-- 右側：篩選器 -->
        <div class="lg:w-96">
            <form method="GET" class="bg-slate-800/30 rounded-2xl p-4 border border-white/5 space-y-3">
                <div class="flex gap-2">
                    <div class="flex-1">
                        <select name="month" onchange="this.form.submit()" class="w-full bg-slate-900/50 border-slate-700 rounded-xl text-white text-sm py-2.5">
                            <option value="">全部月份</option>
                            <?php foreach ($months as $m => $label): ?>
                            <option value="<?php echo $m; ?>" <?php echo $filter_month == $m ? 'selected' : ''; ?>><?php echo $label; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="flex-1">
                        <select name="status" onchange="this.form.submit()" class="w-full bg-slate-900/50 border-slate-700 rounded-xl text-white text-sm py-2.5">
                            <option value="">全部狀態</option>
                            <option value="pending" <?php echo $filter_status == 'pending' ? 'selected' : ''; ?>>待付款</option>
                            <option value="paid" <?php echo $filter_status == 'paid' ? 'selected' : ''; ?>>待審核</option>
                            <option value="verified" <?php echo $filter_status == 'verified' ? 'selected' : ''; ?>>已完成</option>
                        </select>
                    </div>
                </div>
                <div class="relative">
                    <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-500 text-sm"></i>
                    <input type="text" name="search" value="<?php echo htmlspecialchars($filter_search); ?>" 
                           placeholder="搜尋學員或後5碼..."
                           class="w-full bg-slate-900/50 border-slate-700 rounded-xl text-white text-sm py-2.5 pl-10">
                </div>
                <a href="?export=excel<?php echo $filter_status ? '&status='.$filter_status : ''; ?><?php echo $filter_month ? '&month='.$filter_month : ''; ?><?php echo $filter_search ? '&search='.urlencode($filter_search) : ''; ?>" 
                   class="w-full bg-green-500/10 hover:bg-green-500/20 border border-green-500/20 text-green-400 rounded-xl py-2.5 text-sm font-bold transition-all flex items-center justify-center gap-2">
                    <i class="fas fa-file-excel"></i>
                    匯出 Excel
                </a>
            </form>
        </div>
    </div>

    <!-- 訂單列表 -->
    <div class="bg-slate-800/30 rounded-2xl border border-white/5 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-white/5 bg-slate-900/50">
                        <th class="text-left p-4 text-slate-400 font-bold text-xs uppercase">訂單編號</th>
                        <th class="text-left p-4 text-slate-400 font-bold text-xs uppercase">學員</th>
                        <th class="text-left p-4 text-slate-400 font-bold text-xs uppercase">方案</th>
                        <th class="text-right p-4 text-slate-400 font-bold text-xs uppercase">金額</th>
                        <th class="text-center p-4 text-slate-400 font-bold text-xs uppercase">後5碼</th>
                        <th class="text-center p-4 text-slate-400 font-bold text-xs uppercase">狀態</th>
                        <th class="text-left p-4 text-slate-400 font-bold text-xs uppercase">建立時間</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $o): 
                        $status = $status_labels[$o['payment_status']] ?? $status_labels['pending'];
                    ?>
                    <tr class="border-b border-white/5 hover:bg-white/5 transition-colors">
                        <td class="p-4">
                            <span class="font-mono text-slate-400">#<?php echo str_pad($o['id'], 5, '0', STR_PAD_LEFT); ?></span>
                        </td>
                        <td class="p-4">
                            <div class="text-white font-medium"><?php echo htmlspecialchars($o['user_nickname'] ?: $o['user_name']); ?></div>
                            <div class="text-xs text-slate-500"><?php echo htmlspecialchars($o['username']); ?></div>
                        </td>
                        <td class="p-4">
                            <div class="text-white"><?php echo htmlspecialchars($o['package_name']); ?></div>
                            <div class="text-xs text-slate-500"><?php echo $o['credit_amount']; ?> 點</div>
                        </td>
                        <td class="p-4 text-right">
                            <span class="text-white font-bold">$<?php echo number_format($o['amount']); ?></span>
                        </td>
                        <td class="p-4 text-center">
                            <?php if ($o['transfer_note']): ?>
                                <span class="font-mono text-emerald-400 font-bold"><?php echo htmlspecialchars($o['transfer_note']); ?></span>
                            <?php else: ?>
                                <span class="text-slate-600">-</span>
                            <?php endif; ?>
                        </td>
                        <td class="p-4 text-center">
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold <?php echo $status['class']; ?>">
                                <i class="fas <?php echo $status['icon']; ?>"></i>
                                <?php echo $status['label']; ?>
                            </span>
                        </td>
                        <td class="p-4 text-slate-400">
                            <?php echo date('Y/m/d H:i', strtotime($o['created_at'])); ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <?php if (count($orders) == 0): ?>
        <div class="py-16 text-center text-slate-500">
            <i class="fas fa-receipt text-4xl mb-3 opacity-50"></i>
            <p>沒有符合條件的訂單紀錄</p>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once '../includes/admin_footer.php'; ?>
