<?php
require_once '../config.php';
requireRole('student');
require_once '../includes/header.php';

$message = '';
$error = '';

// 處理提交客服訊息
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['subject'])) {
    $subject = trim($_POST['subject']);
    $content = trim($_POST['content']);
    $category = $_POST['category'] ?? 'general';
    
    if (empty($subject) || empty($content)) {
        $error = '請填寫完整的主旨和內容';
    } else {
        try {
            $stmt = $pdo->prepare("INSERT INTO support_tickets (user_id, category, subject, content, status) VALUES (?, ?, ?, ?, 'open')");
            $stmt->execute([$_SESSION['user_id'], $category, $subject, $content]);
            $message = '您的問題已成功提交，我們將盡快回覆您！';
        } catch (Exception $e) {
            $error = '提交失敗，請稍後再試';
        }
    }
}

// 取得用戶的客服紀錄
$tickets = [];
try {
    $stmt = $pdo->prepare("SELECT * FROM support_tickets WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
    $stmt->execute([$_SESSION['user_id']]);
    $tickets = $stmt->fetchAll();
} catch (Exception $e) {
    // 表格可能不存在
}

// 分類對應
$categories = [
    'booking' => ['label' => '預約問題', 'icon' => 'fa-calendar-alt', 'color' => 'blue'],
    'payment' => ['label' => '付款問題', 'icon' => 'fa-credit-card', 'color' => 'green'],
    'coach' => ['label' => '教練相關', 'icon' => 'fa-user-tie', 'color' => 'purple'],
    'technical' => ['label' => '技術問題', 'icon' => 'fa-cogs', 'color' => 'orange'],
    'general' => ['label' => '一般諮詢', 'icon' => 'fa-comment-dots', 'color' => 'slate']
];

$status_labels = [
    'open' => ['label' => '待處理', 'class' => 'bg-yellow-500/20 text-yellow-400'],
    'in_progress' => ['label' => '處理中', 'class' => 'bg-blue-500/20 text-blue-400'],
    'resolved' => ['label' => '已解決', 'class' => 'bg-green-500/20 text-green-400'],
    'closed' => ['label' => '已關閉', 'class' => 'bg-slate-500/20 text-slate-400']
];
?>

<div class="container py-12 max-w-6xl">
    <!-- Header -->
    <div class="text-center mb-12">
        <div class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-green-500/10 border border-green-500/20 text-green-400 text-sm font-medium mb-4">
            <i class="fas fa-headset"></i> 客戶服務
        </div>
        <h1 class="text-3xl md:text-4xl font-black text-white mb-4">需要幫助嗎？</h1>
        <p class="text-slate-400 text-lg">我們隨時為您提供協助，請選擇最適合的聯繫方式</p>
    </div>

    <?php if ($message): ?>
        <div class="mb-8 p-4 rounded-xl bg-green-500/10 border border-green-500/20 text-green-400 flex items-center gap-3">
            <i class="fas fa-check-circle text-xl"></i>
            <span><?php echo htmlspecialchars($message); ?></span>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="mb-8 p-4 rounded-xl bg-red-500/10 border border-red-500/20 text-red-400 flex items-center gap-3">
            <i class="fas fa-exclamation-circle text-xl"></i>
            <span><?php echo htmlspecialchars($error); ?></span>
        </div>
    <?php endif; ?>

    <!-- Quick Contact Cards -->
    <div class="grid md:grid-cols-3 gap-6 mb-12">
        <a href="tel:0981881799" class="group glass-card p-6 hover:border-green-500/30 transition-all">
            <div class="flex items-center gap-4">
                <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-green-500/20 to-green-500/5 flex items-center justify-center text-green-400 group-hover:scale-110 transition-transform">
                    <i class="fas fa-phone text-2xl"></i>
                </div>
                <div>
                    <div class="text-white font-bold text-lg">電話客服</div>
                    <div class="text-slate-400">0981-881-799</div>
                </div>
            </div>
            <div class="mt-4 text-sm text-slate-500">
                <i class="fas fa-clock mr-1"></i> 週一至週日 09:00-21:00
            </div>
        </a>

        <a href="https://line.me/ti/p/~fashiontennis" target="_blank" class="group glass-card p-6 hover:border-green-500/30 transition-all">
            <div class="flex items-center gap-4">
                <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-green-500/20 to-green-500/5 flex items-center justify-center text-green-400 group-hover:scale-110 transition-transform">
                    <i class="fab fa-line text-2xl"></i>
                </div>
                <div>
                    <div class="text-white font-bold text-lg">LINE 客服</div>
                    <div class="text-slate-400">@fashiontennis</div>
                </div>
            </div>
            <div class="mt-4 text-sm text-slate-500">
                <i class="fas fa-bolt mr-1"></i> 最快回覆管道
            </div>
        </a>

        <a href="mailto:Fashiontennis8@gmail.com" class="group glass-card p-6 hover:border-blue-500/30 transition-all">
            <div class="flex items-center gap-4">
                <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-blue-500/20 to-blue-500/5 flex items-center justify-center text-blue-400 group-hover:scale-110 transition-transform">
                    <i class="fas fa-envelope text-2xl"></i>
                </div>
                <div>
                    <div class="text-white font-bold text-lg">電子信箱</div>
                    <div class="text-slate-400 text-sm">Fashiontennis8@gmail.com</div>
                </div>
            </div>
            <div class="mt-4 text-sm text-slate-500">
                <i class="fas fa-reply mr-1"></i> 24小時內回覆
            </div>
        </a>
    </div>

    <div class="grid lg:grid-cols-2 gap-8">
        <!-- Submit Ticket Form -->
        <div class="glass-card p-8">
            <h2 class="text-xl font-bold text-white mb-6 flex items-center gap-3">
                <i class="fas fa-paper-plane text-green-400"></i>
                提交問題
            </h2>
            
            <form method="POST" class="space-y-6">
                <div>
                    <label class="block text-sm font-medium text-slate-400 mb-2">問題類別</label>
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                        <?php foreach ($categories as $key => $cat): ?>
                            <label class="cursor-pointer">
                                <input type="radio" name="category" value="<?php echo $key; ?>" class="hidden peer" <?php echo $key == 'general' ? 'checked' : ''; ?>>
                                <div class="p-3 rounded-xl border border-white/10 text-center peer-checked:border-green-500/50 peer-checked:bg-green-500/10 transition-all hover:border-white/20">
                                    <i class="fas <?php echo $cat['icon']; ?> text-<?php echo $cat['color']; ?>-400 mb-1"></i>
                                    <div class="text-sm text-slate-300"><?php echo $cat['label']; ?></div>
                                </div>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-400 mb-2">主旨</label>
                    <input type="text" name="subject" required
                           class="w-full px-4 py-3 rounded-xl bg-slate-800/50 border border-white/10 text-white placeholder-slate-500 focus:border-green-500/50 focus:outline-none transition-colors"
                           placeholder="請簡述您的問題">
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-400 mb-2">詳細說明</label>
                    <textarea name="content" rows="5" required
                              class="w-full px-4 py-3 rounded-xl bg-slate-800/50 border border-white/10 text-white placeholder-slate-500 focus:border-green-500/50 focus:outline-none transition-colors resize-none"
                              placeholder="請詳細描述您遇到的問題，我們會盡快為您處理"></textarea>
                </div>

                <button type="submit" class="w-full py-4 rounded-xl bg-gradient-to-r from-green-500 to-emerald-600 text-white font-bold hover:shadow-lg hover:shadow-green-500/25 transition-all">
                    <i class="fas fa-paper-plane mr-2"></i> 提交問題
                </button>
            </form>
        </div>

        <!-- FAQ Section（從資料庫動態讀取） -->
        <?php
        $support_faqs = [];
        try {
            $support_faqs = $pdo->query("SELECT * FROM faqs WHERE is_active = 1 ORDER BY sort_order, id")->fetchAll();
        } catch (Exception $e) {}
        ?>
        <?php if (!empty($support_faqs)): ?>
        <div class="glass-card p-8">
            <h2 class="text-xl font-bold text-white mb-6 flex items-center gap-3">
                <i class="fas fa-question-circle text-blue-400"></i>
                常見問題
            </h2>
            
            <div class="space-y-4" x-data="{ open: null }">
                <?php foreach ($support_faqs as $fi => $faq): ?>
                <div class="border border-white/10 rounded-xl overflow-hidden">
                    <button @click="open = open === <?php echo $fi; ?> ? null : <?php echo $fi; ?>" class="w-full px-5 py-4 text-left flex items-center justify-between hover:bg-white/5 transition-colors">
                        <span class="text-white font-medium"><?php echo htmlspecialchars($faq['question']); ?></span>
                        <i class="fas fa-chevron-down text-slate-400 transition-transform" :class="open === <?php echo $fi; ?> ? 'rotate-180' : ''"></i>
                    </button>
                    <div x-show="open === <?php echo $fi; ?>" x-collapse class="px-5 pb-4 text-slate-400 text-sm leading-relaxed">
                        <?php echo nl2br(htmlspecialchars($faq['answer'])); ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Ticket History -->
    <?php if (!empty($tickets)): ?>
    <div class="mt-12">
        <h2 class="text-xl font-bold text-white mb-6 flex items-center gap-3">
            <i class="fas fa-history text-purple-400"></i>
            我的問題紀錄
        </h2>
        
        <div class="glass-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-slate-800/50">
                        <tr>
                            <th class="px-6 py-4 text-left text-xs font-bold text-slate-400 uppercase">類別</th>
                            <th class="px-6 py-4 text-left text-xs font-bold text-slate-400 uppercase">主旨</th>
                            <th class="px-6 py-4 text-left text-xs font-bold text-slate-400 uppercase">狀態</th>
                            <th class="px-6 py-4 text-left text-xs font-bold text-slate-400 uppercase">提交時間</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        <?php foreach ($tickets as $ticket): ?>
                            <?php $cat = $categories[$ticket['category']] ?? $categories['general']; ?>
                            <?php $status = $status_labels[$ticket['status']] ?? $status_labels['open']; ?>
                            <tr class="hover:bg-white/5 transition-colors">
                                <td class="px-6 py-4">
                                    <span class="inline-flex items-center gap-2 text-<?php echo $cat['color']; ?>-400">
                                        <i class="fas <?php echo $cat['icon']; ?>"></i>
                                        <?php echo $cat['label']; ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-white"><?php echo htmlspecialchars($ticket['subject']); ?></td>
                                <td class="px-6 py-4">
                                    <span class="px-3 py-1 rounded-full text-xs font-medium <?php echo $status['class']; ?>">
                                        <?php echo $status['label']; ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-slate-400 text-sm">
                                    <?php echo date('Y/m/d H:i', strtotime($ticket['created_at'])); ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php require_once '../includes/footer.php'; ?>
