<?php
require_once '../config.php';
requireRole('student');

// 讀取銀行資訊
$bank_info = getSetting('bank_info', '請聯繫管理員索取匯款帳號');

// 檢查未處理訂單數量（pending + paid，上限 5 筆）
$pending_order_limit = 5;
$pending_stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id = ? AND payment_status IN ('pending', 'paid')");
$pending_stmt->execute([$_SESSION['user_id']]);
$pending_order_count = (int)$pending_stmt->fetchColumn();
$can_purchase = $pending_order_count < $pending_order_limit;

// 處理下單邏輯 (移至 Header 輸出之前)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['package_id'])) {
    $package_id = intval($_POST['package_id']);
    try {
        if (!$can_purchase) {
            $_SESSION['order_error'] = '您目前有 ' . $pending_order_count . ' 筆未處理訂單（上限 ' . $pending_order_limit . ' 筆），請等待管理員審核後再購買。';
            header('Location: buy_package.php');
            exit;
        }
        $stmt = $pdo->prepare("SELECT * FROM packages WHERE id = ? AND is_active = 1");
        $stmt->execute([$package_id]);
        $package = $stmt->fetch();
        if ($package) {
            $stmt = $pdo->prepare("INSERT INTO orders (user_id, package_id, original_amount, amount, payment_status) VALUES (?, ?, ?, ?, 'pending')");
            $stmt->execute([$_SESSION['user_id'], $package['id'], $package['price'], $package['price']]);
            header("Location: my_orders.php?new_order=1");
            exit;
        }
    } catch(PDOException $e) { $error = $e->getMessage(); }
}

require_once '../includes/header.php'; // HTML 開始輸出

$packages = $pdo->query("SELECT * FROM packages WHERE is_active = 1 ORDER BY price ASC")->fetchAll();

// 讀取 flash 錯誤訊息
$order_error = $_SESSION['order_error'] ?? '';
unset($_SESSION['order_error']);
?>

<div class="container py-16" x-data="{ showModal: false, selectedPkg: null }">
    <?php if ($order_error): ?>
    <div class="mb-8 p-5 rounded-2xl bg-red-500/10 border border-red-500/20 text-red-400 flex items-center gap-4 max-w-3xl mx-auto">
        <i class="fas fa-exclamation-triangle text-2xl"></i>
        <div>
            <div class="font-bold"><?php echo htmlspecialchars($order_error); ?></div>
            <a href="my_orders.php" class="text-sm underline hover:text-red-300">前往查看訂單狀態</a>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!$can_purchase): ?>
    <div class="mb-8 p-5 rounded-2xl bg-amber-500/10 border border-amber-500/20 text-amber-400 flex items-center gap-4 max-w-3xl mx-auto">
        <i class="fas fa-lock text-2xl"></i>
        <div>
            <div class="font-bold">儲值暫時鎖定</div>
            <div class="text-sm text-amber-400/80">您有 <?php echo $pending_order_count; ?> 筆未處理訂單（上限 <?php echo $pending_order_limit; ?> 筆），待管理員審核通過後即可繼續購買。</div>
            <a href="my_orders.php" class="text-sm underline hover:text-amber-300 mt-1 inline-block">查看訂單狀態 →</a>
        </div>
    </div>
    <?php endif; ?>
    <div class="text-center max-w-3xl mx-auto mb-16">
        <h1 class="text-4xl font-bold text-white mb-4">點數儲值方案</h1>
        <p class="text-slate-400 text-lg">
            請選擇適合您的方案。下單後請依照指示匯款，並於「交易紀錄」回報後五碼。<br>
            <span class="text-accent font-bold">備註請填寫：<?php echo htmlspecialchars($_SESSION['name']); ?> (ID: <?php echo $_SESSION['user_id']; ?>)</span>
        </p>
    </div>

    <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-8">
        <?php foreach ($packages as $pkg): ?>
            <div class="glass-card flex flex-col hover:border-accent/50 transition-colors relative group">
                <div class="absolute top-0 left-0 w-full h-1 bg-gradient-to-r from-accent to-orange-600 opacity-0 group-hover:opacity-100 transition-opacity"></div>
                
                <div class="mb-6">
                    <h3 class="text-2xl font-bold text-white mb-2"><?php echo htmlspecialchars($pkg['name']); ?></h3>
                    <div class="text-sm text-slate-400"><?php echo htmlspecialchars($pkg['description']); ?></div>
                </div>
                
                <div class="flex items-baseline gap-1 mb-8">
                    <span class="text-sm text-slate-500 font-bold">NT$</span>
                    <span class="text-5xl font-black text-white tracking-tight"><?php echo number_format($pkg['price']); ?></span>
                </div>

                <div class="flex items-center gap-3 mb-8 bg-slate-800/50 p-4 rounded-xl border border-white/5">
                    <div class="w-10 h-10 rounded-full bg-accent/20 flex items-center justify-center text-accent">
                        <i class="fas fa-coins"></i>
                    </div>
                    <div>
                        <div class="text-xs text-slate-400 uppercase font-bold">獲得點數</div>
                        <div class="text-xl font-bold text-white"><?php echo $pkg['credit_amount']; ?> 點</div>
                    </div>
                </div>

                <?php if ($can_purchase): ?>
                <button @click="showModal = true; selectedPkg = <?php echo htmlspecialchars(json_encode($pkg)); ?>" 
                        class="mt-auto w-full py-4 rounded-xl bg-white text-primary font-black text-lg hover:bg-accent hover:text-white transition-all shadow-lg">
                    選擇此方案
                </button>
                <?php else: ?>
                <div class="mt-auto w-full py-4 rounded-xl bg-slate-700 text-slate-400 font-bold text-lg text-center cursor-not-allowed">
                    <i class="fas fa-lock mr-2"></i>暫時無法購買
                </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Payment Instruction Modal -->
    <div x-show="showModal" style="display:none" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div x-show="showModal" x-transition.opacity class="absolute inset-0 bg-black/90 backdrop-blur-sm" @click="showModal = false"></div>
        
        <div x-show="showModal" x-transition.scale class="relative w-full max-w-lg bg-slate-900 border border-white/10 rounded-2xl shadow-2xl overflow-hidden">
            <div class="p-6 border-b border-white/10 flex justify-between items-center bg-slate-800">
                <h3 class="text-xl font-bold text-white">確認購買</h3>
                <button @click="showModal = false" class="text-slate-400 hover:text-white"><i class="fas fa-times text-xl"></i></button>
            </div>
            
            <div class="p-8">
                <div class="bg-blue-500/10 border border-blue-500/20 rounded-xl p-4 mb-6 flex gap-4">
                    <i class="fas fa-info-circle text-blue-400 text-xl mt-1"></i>
                    <div class="text-sm text-blue-300">
                        請確認下方匯款資訊。下單後系統將建立一筆「待付款」訂單，請您完成轉帳後再回報。
                    </div>
                </div>

                <div class="space-y-4 mb-8">
                    <div>
                        <label class="text-xs text-slate-500 uppercase font-bold block mb-1">購買方案</label>
                        <div class="text-white text-lg font-bold" x-text="selectedPkg.name"></div>
                    </div>
                    <div>
                        <label class="text-xs text-slate-500 uppercase font-bold block mb-1">應付金額</label>
                        <div class="text-accent text-2xl font-black">NT$ <span x-text="selectedPkg.price"></span></div>
                    </div>
                    <div class="border-t border-white/10 pt-4">
                        <label class="text-xs text-slate-500 uppercase font-bold block mb-2">匯款帳號</label>
                        <div class="bg-black/30 p-4 rounded-lg font-mono text-sm text-slate-300 leading-relaxed border border-white/5">
                            <?php echo $bank_info; ?>
                        </div>
                    </div>
                    <div>
                        <label class="text-xs text-slate-500 uppercase font-bold block mb-1">轉帳備註</label>
                        <div class="text-white font-mono bg-slate-800 px-3 py-2 rounded border border-white/10">
                            <?php echo htmlspecialchars($_SESSION['name']); ?> (ID: <?php echo $_SESSION['user_id']; ?>)
                        </div>
                    </div>
                </div>

                <form method="POST">
                    <input type="hidden" name="package_id" :value="selectedPkg.id">
                    <button type="submit" class="btn btn-primary w-full py-4 text-lg shadow-neon">
                        確認下單，我會去匯款
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
