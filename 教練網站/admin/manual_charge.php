<?php
require_once '../config.php';
requireRole('admin');

$message = '';
$error = '';

// 處理新增補單扣款
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'add_charge') {
    $student_id = intval($_POST['student_id']);
    $amount = floatval($_POST['amount']);
    $reason = trim($_POST['reason']);
    $description = trim($_POST['description']);
    
    if ($student_id && $amount > 0 && $reason) {
        try {
            $pdo->beginTransaction();
            
            // 檢查學生是否存在
            $student = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'student'");
            $student->execute([$student_id]);
            $student_data = $student->fetch();
            
            if (!$student_data) {
                throw new Exception('學生不存在');
            }
            
            // 檢查學生點數是否足夠
            if ($student_data['credits'] < $amount) {
                throw new Exception('學生點數不足（目前：' . $student_data['credits'] . ' 點）');
            }
            
            // 扣除學生點數
            $pdo->prepare("UPDATE users SET credits = credits - ? WHERE id = ?")->execute([$amount, $student_id]);
            
            // 新增補單扣款紀錄
            $pdo->prepare("
                INSERT INTO manual_charges (student_id, amount, reason, description, created_by, created_at)
                VALUES (?, ?, ?, ?, ?, NOW())
            ")->execute([$student_id, $amount, $reason, $description, $_SESSION['user_id']]);
            
            $pdo->commit();
            $message = "補單扣款成功！已從 {$student_data['name']} 扣除 {$amount} 點";
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = '新增失敗: ' . $e->getMessage();
        }
    } else {
        $error = '請填寫所有必填欄位';
    }
}

// 查詢所有補單扣款紀錄
$filter_student = isset($_GET['student']) ? trim($_GET['student']) : '';
$filter_month = isset($_GET['month']) ? $_GET['month'] : '';

$sql = "
    SELECT mc.*, 
           s.name as student_name, s.username as student_username, s.credits as student_credits,
           a.name as admin_name
    FROM manual_charges mc
    JOIN users s ON mc.student_id = s.id
    JOIN users a ON mc.created_by = a.id
    WHERE 1=1
";
$params = [];

if ($filter_student) {
    $sql .= " AND (s.name LIKE ? OR s.username LIKE ?)";
    $params[] = "%$filter_student%";
    $params[] = "%$filter_student%";
}
if ($filter_month) {
    $sql .= " AND DATE_FORMAT(mc.created_at, '%Y-%m') = ?";
    $params[] = $filter_month;
}

$sql .= " ORDER BY mc.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$charges = $stmt->fetchAll();

// 統計
$total_amount = array_sum(array_column($charges, 'amount'));
$total_count = count($charges);

// 月份選項
$months = [];
for ($i = 0; $i < 12; $i++) {
    $m = date('Y-m', strtotime("-$i months"));
    $months[$m] = date('Y年n月', strtotime("-$i months"));
}

// 取得所有學生
$students = $pdo->query("SELECT id, name, username, credits FROM users WHERE role = 'student' AND is_active = 1 ORDER BY name")->fetchAll();

$page_title = '補單扣款管理';
require_once '../includes/admin_header.php';
?>

<div class="container py-6 max-w-7xl mx-auto">
    <?php if ($message): ?>
    <div class="mb-6 p-4 rounded-xl bg-green-500/10 border border-green-500/20 text-green-400">
        <i class="fas fa-check-circle mr-2"></i><?php echo htmlspecialchars($message); ?>
    </div>
    <?php endif; ?>
    
    <?php if ($error): ?>
    <div class="mb-6 p-4 rounded-xl bg-red-500/10 border border-red-500/20 text-red-400">
        <i class="fas fa-exclamation-circle mr-2"></i><?php echo htmlspecialchars($error); ?>
    </div>
    <?php endif; ?>
    
    <!-- 頂部工具列 -->
    <div class="flex flex-col lg:flex-row gap-4 mb-6">
        <!-- 左側：標題與統計 -->
        <div class="flex-1">
            <div class="flex items-center gap-4 mb-4">
                <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-red-500 to-pink-600 flex items-center justify-center shadow-lg shadow-red-500/30">
                    <i class="fas fa-file-invoice text-2xl text-white"></i>
                </div>
                <div>
                    <h1 class="text-2xl font-black text-white">補單扣款管理</h1>
                    <p class="text-slate-400 text-sm">手動對學生進行點數扣款</p>
                </div>
            </div>
            
            <!-- 快速統計 -->
            <div class="grid grid-cols-2 gap-2">
                <div class="bg-slate-800/50 rounded-xl p-3 border border-white/5 text-center">
                    <div class="text-2xl font-black text-white"><?php echo $total_count; ?></div>
                    <div class="text-[10px] text-slate-500 uppercase tracking-wider">總筆數</div>
                </div>
                <div class="bg-slate-800/50 rounded-xl p-3 border border-white/5 text-center">
                    <div class="text-2xl font-black text-red-400"><?php echo number_format($total_amount); ?></div>
                    <div class="text-[10px] text-slate-500 uppercase tracking-wider">總扣款點數</div>
                </div>
            </div>
        </div>
        
        <!-- 右側：新增表單 -->
        <div class="lg:w-96">
            <form method="POST" class="bg-slate-800/30 rounded-2xl p-4 border border-white/5 space-y-3">
                <input type="hidden" name="action" value="add_charge">
                <h3 class="font-bold text-white mb-2"><i class="fas fa-plus-circle mr-2 text-red-400"></i>新增補單扣款</h3>
                
                <div>
                    <label class="block text-xs text-slate-400 mb-1">選擇學生 *</label>
                    <select name="student_id" required class="w-full bg-slate-900/50 border-slate-700 rounded-xl text-white text-sm py-2.5">
                        <option value="">請選擇學生</option>
                        <?php foreach ($students as $s): ?>
                        <option value="<?php echo $s['id']; ?>">
                            <?php echo htmlspecialchars($s['name']); ?> (<?php echo htmlspecialchars($s['username']); ?>) - <?php echo number_format($s['credits']); ?> 點
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div>
                    <label class="block text-xs text-slate-400 mb-1">扣款點數 *</label>
                    <input type="number" name="amount" step="0.01" min="0.01" required 
                           class="w-full bg-slate-900/50 border-slate-700 rounded-xl text-white text-sm py-2.5 px-3"
                           placeholder="輸入扣款點數">
                </div>
                
                <div>
                    <label class="block text-xs text-slate-400 mb-1">扣款原因 *</label>
                    <input type="text" name="reason" required 
                           class="w-full bg-slate-900/50 border-slate-700 rounded-xl text-white text-sm py-2.5 px-3"
                           placeholder="例如：補登課程費用">
                </div>
                
                <div>
                    <label class="block text-xs text-slate-400 mb-1">詳細說明</label>
                    <textarea name="description" rows="2" 
                              class="w-full bg-slate-900/50 border-slate-700 rounded-xl text-white text-sm py-2.5 px-3"
                              placeholder="選填，可補充說明"></textarea>
                </div>
                
                <button type="submit" class="w-full bg-red-500 hover:bg-red-600 text-white font-bold py-2.5 rounded-xl transition-all">
                    <i class="fas fa-check mr-2"></i>確認扣款
                </button>
            </form>
        </div>
    </div>
    
    <!-- 篩選器 -->
    <form method="GET" class="glass-card p-4 mb-4 flex gap-3">
        <div class="flex-1">
            <input type="text" name="student" value="<?php echo htmlspecialchars($filter_student); ?>" 
                   placeholder="搜尋學生姓名或帳號..."
                   class="w-full bg-slate-900/50 border-slate-700 rounded-xl text-white text-sm py-2.5 px-3">
        </div>
        <div class="w-48">
            <select name="month" class="w-full bg-slate-900/50 border-slate-700 rounded-xl text-white text-sm py-2.5">
                <option value="">全部月份</option>
                <?php foreach ($months as $m => $label): ?>
                <option value="<?php echo $m; ?>" <?php echo $filter_month == $m ? 'selected' : ''; ?>><?php echo $label; ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="px-6 py-2.5 bg-accent hover:bg-accent/80 text-white font-bold rounded-xl transition-all">
            <i class="fas fa-search mr-2"></i>查詢
        </button>
        <a href="export.php?type=student_transactions&student=<?php echo urlencode($filter_student); ?>&month=<?php echo urlencode($filter_month); ?>" 
           class="px-6 py-2.5 bg-emerald-500 hover:bg-emerald-600 text-white font-bold rounded-xl transition-all">
            <i class="fas fa-file-excel mr-2"></i>匯出 Excel
        </a>
    </form>

    <!-- 扣款紀錄列表 -->
    <div class="bg-slate-800/30 rounded-2xl border border-white/5 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-white/5 bg-slate-900/50">
                        <th class="text-left p-4 text-slate-400 font-bold text-xs uppercase">編號</th>
                        <th class="text-left p-4 text-slate-400 font-bold text-xs uppercase">學生</th>
                        <th class="text-right p-4 text-slate-400 font-bold text-xs uppercase">扣款點數</th>
                        <th class="text-left p-4 text-slate-400 font-bold text-xs uppercase">原因</th>
                        <th class="text-left p-4 text-slate-400 font-bold text-xs uppercase">詳細說明</th>
                        <th class="text-left p-4 text-slate-400 font-bold text-xs uppercase">操作人員</th>
                        <th class="text-left p-4 text-slate-400 font-bold text-xs uppercase">建立時間</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($charges)): ?>
                    <tr>
                        <td colspan="7" class="p-12 text-center text-slate-500">
                            <i class="fas fa-inbox text-4xl mb-2"></i>
                            <p>尚無補單扣款紀錄</p>
                        </td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($charges as $c): ?>
                    <tr class="border-b border-white/5 hover:bg-white/5 transition-colors">
                        <td class="p-4 text-slate-400 font-mono">#<?php echo $c['id']; ?></td>
                        <td class="p-4">
                            <div class="font-bold text-white"><?php echo htmlspecialchars($c['student_name']); ?></div>
                            <div class="text-xs text-slate-500"><?php echo htmlspecialchars($c['student_username']); ?></div>
                            <div class="text-xs text-slate-500">目前點數：<?php echo number_format($c['student_credits']); ?> 點</div>
                        </td>
                        <td class="p-4 text-right">
                            <span class="font-bold text-red-400 text-lg">-<?php echo number_format($c['amount']); ?></span>
                            <span class="text-slate-500 text-xs ml-1">點</span>
                        </td>
                        <td class="p-4">
                            <span class="px-2 py-1 rounded-lg bg-red-500/20 text-red-400 text-xs font-bold">
                                <?php echo htmlspecialchars($c['reason']); ?>
                            </span>
                        </td>
                        <td class="p-4 text-slate-400 text-xs">
                            <?php echo $c['description'] ? htmlspecialchars($c['description']) : '-'; ?>
                        </td>
                        <td class="p-4 text-slate-400 text-xs">
                            <?php echo htmlspecialchars($c['admin_name']); ?>
                        </td>
                        <td class="p-4 text-slate-400 text-xs font-mono">
                            <?php echo date('Y/m/d H:i', strtotime($c['created_at'])); ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
