<?php
require_once '../config.php';
requireRole('admin');

$page_title = '訂單審核';
$message = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['approve_order_id'])) {
    try {
        $pdo->beginTransaction();
        $oid = intval($_POST['approve_order_id']);
        $stmt_o = $pdo->prepare("SELECT o.*, p.credit_amount FROM orders o JOIN packages p ON o.package_id=p.id WHERE o.id=? FOR UPDATE");
        $stmt_o->execute([$oid]);
        $order = $stmt_o->fetch();
        if ($order && $order['payment_status']=='paid') {
            $pdo->prepare("UPDATE orders SET payment_status='verified', updated_at=NOW() WHERE id=?")->execute([$oid]);
            $pdo->prepare("UPDATE users SET credits=credits+? WHERE id=?")->execute([$order['credit_amount'], $order['user_id']]);
            $pdo->commit();
            $message = "訂單 #$oid 已放行。";
        }
    } catch(Exception $e) { $pdo->rollBack(); }
}

$orders = $pdo->query("SELECT o.*, u.username, u.name, p.name as pname FROM orders o JOIN users u ON o.user_id=u.id JOIN packages p ON o.package_id=p.id WHERE o.payment_status IN ('paid','pending') ORDER BY FIELD(o.payment_status, 'paid', 'pending'), o.created_at ASC")->fetchAll();

require_once '../includes/admin_header.php';
?>

<?php
$pending_count = count(array_filter($orders, fn($o) => $o['payment_status'] == 'pending'));
$paid_count = count(array_filter($orders, fn($o) => $o['payment_status'] == 'paid'));
$total_amount = array_sum(array_column(array_filter($orders, fn($o) => $o['payment_status'] == 'paid'), 'amount'));
?>

<div class="container py-6 max-w-6xl mx-auto">
    <?php if ($message): ?>
    <div class="mb-4 p-4 rounded-xl bg-green-500/10 border border-green-500/20 text-green-400 flex items-center gap-3 animate-pulse">
        <i class="fas fa-check-circle text-xl"></i> <?php echo htmlspecialchars($message); ?>
    </div>
    <?php endif; ?>

    <!-- 頂部工具列 -->
    <div class="flex flex-col lg:flex-row gap-4 mb-6">
        <div class="flex-1">
            <div class="flex items-center gap-4 mb-4">
                <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-amber-500 to-orange-600 flex items-center justify-center shadow-lg shadow-amber-500/30">
                    <i class="fas fa-check-double text-2xl text-white"></i>
                </div>
                <div>
                    <h1 class="text-2xl font-black text-white">訂單審核中心</h1>
                    <p class="text-slate-400 text-sm">處理學員匯款與點數發放</p>
                </div>
            </div>
            
            <!-- 快速統計 -->
            <div class="grid grid-cols-3 gap-2">
                <div class="bg-slate-800/50 rounded-xl p-3 border border-white/5 text-center">
                    <div class="text-2xl font-black text-amber-400"><?php echo $paid_count; ?></div>
                    <div class="text-[10px] text-slate-500 uppercase tracking-wider">待放行</div>
                </div>
                <div class="bg-slate-800/50 rounded-xl p-3 border border-white/5 text-center">
                    <div class="text-2xl font-black text-slate-400"><?php echo $pending_count; ?></div>
                    <div class="text-[10px] text-slate-500 uppercase tracking-wider">等待中</div>
                </div>
                <div class="bg-slate-800/50 rounded-xl p-3 border border-white/5 text-center">
                    <div class="text-2xl font-black text-emerald-400">$<?php echo number_format($total_amount/1000, 0); ?>K</div>
                    <div class="text-[10px] text-slate-500 uppercase tracking-wider">待放行金額</div>
                </div>
            </div>
        </div>
    </div>

    <!-- 訂單列表 -->
    <div class="space-y-3">
        <?php foreach ($orders as $o): ?>
        <div class="bg-slate-800/30 rounded-2xl border border-white/5 overflow-hidden hover:border-<?php echo $o['payment_status']=='paid' ? 'amber' : 'slate'; ?>-500/30 transition-all group">
            <div class="flex flex-col md:flex-row">
                <!-- 狀態指示條 -->
                <div class="w-full md:w-1.5 <?php echo $o['payment_status']=='paid' ? 'bg-gradient-to-b from-amber-400 to-orange-500' : 'bg-slate-700'; ?>"></div>
                
                <div class="flex-1 p-5">
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <!-- 訂單資訊 -->
                        <div class="flex items-center gap-4">
                            <div class="w-12 h-12 rounded-xl <?php echo $o['payment_status']=='paid' ? 'bg-amber-500/20 text-amber-400' : 'bg-slate-700/50 text-slate-500'; ?> flex items-center justify-center">
                                <i class="fas fa-<?php echo $o['payment_status']=='paid' ? 'bell' : 'clock'; ?> text-xl"></i>
                            </div>
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="text-[10px] text-slate-500 font-mono">#<?php echo str_pad($o['id'], 5, '0', STR_PAD_LEFT); ?></span>
                                    <?php if ($o['payment_status']=='paid'): ?>
                                    <span class="px-2 py-0.5 rounded-full bg-amber-500/20 text-amber-400 text-[10px] font-bold animate-pulse">待放行</span>
                                    <?php else: ?>
                                    <span class="px-2 py-0.5 rounded-full bg-slate-700 text-slate-400 text-[10px] font-bold">等待中</span>
                                    <?php endif; ?>
                                </div>
                                <h3 class="text-white font-bold"><?php echo htmlspecialchars($o['pname']); ?></h3>
                                <div class="text-slate-400 text-xs mt-0.5">
                                    <i class="fas fa-user mr-1"></i><?php echo htmlspecialchars($o['name']); ?>
                                    <span class="text-slate-600 mx-2">·</span>
                                    <?php echo date('m/d H:i', strtotime($o['created_at'])); ?>
                                </div>
                            </div>
                        </div>
                        
                        <!-- 金額與操作 -->
                        <div class="flex items-center gap-6">
                            <?php if ($o['payment_status'] == 'paid' && $o['transfer_note']): ?>
                            <div class="text-right">
                                <div class="text-[10px] text-slate-500 uppercase">後5碼</div>
                                <div class="font-mono font-bold text-emerald-400 text-lg"><?php echo htmlspecialchars($o['transfer_note']); ?></div>
                            </div>
                            <?php endif; ?>
                            
                            <div class="text-right">
                                <div class="text-[10px] text-slate-500 uppercase">金額</div>
                                <div class="text-2xl font-black text-white">$<?php echo number_format($o['amount']); ?></div>
                            </div>
                            
                            <?php if ($o['payment_status'] == 'paid'): ?>
                            <form method="POST" onsubmit="return confirm('確認放行點數給 <?php echo htmlspecialchars($o['name']); ?>？');">
                                <input type="hidden" name="approve_order_id" value="<?php echo $o['id']; ?>">
                                <button type="submit" class="px-6 py-3 rounded-xl bg-gradient-to-r from-amber-500 to-orange-500 text-white font-bold shadow-lg shadow-amber-500/25 hover:shadow-amber-500/40 hover:scale-105 transition-all">
                                    <i class="fas fa-check mr-2"></i>放行
                                </button>
                            </form>
                            <?php else: ?>
                            <button disabled class="px-6 py-3 rounded-xl bg-slate-800 text-slate-500 font-bold cursor-not-allowed border border-white/5">
                                等待中
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>

        <?php if(count($orders)==0): ?>
        <div class="bg-slate-800/30 rounded-2xl border border-white/5 py-16 text-center">
            <div class="w-20 h-20 rounded-full bg-emerald-500/10 flex items-center justify-center text-emerald-400 mx-auto mb-4">
                <i class="fas fa-check-circle text-4xl"></i>
            </div>
            <h3 class="text-xl font-bold text-white mb-2">全部處理完畢</h3>
            <p class="text-slate-400">目前沒有待處理的訂單</p>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once '../includes/admin_footer.php'; ?>
