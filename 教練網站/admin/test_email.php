<?php
require_once '../config.php';
requireRole('admin');

$test_result = null;
$test_email = '';
$smtp_log = [];

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['test_email'])) {
    $test_email = trim($_POST['test_email']);
    
    if (!empty($test_email)) {
        require_once __DIR__ . '/../includes/SmtpMailer.php';
        
        $mailer = SmtpMailer::fromConfig();
        if ($mailer) {
            $mailer->setDebug(true);
            $site_name = defined('SITE_NAME') ? SITE_NAME : '風行網球';
            
            $body = "<h3>測試郵件</h3>";
            $body .= "<p>發送時間：" . date('Y-m-d H:i:s') . "</p>";
            $body .= "<p>伺服器：" . ($_SERVER['SERVER_NAME'] ?? 'localhost') . "</p>";
            $body .= "<p>PHP 版本：" . phpversion() . "</p>";
            $body .= "<p style='color:green; font-weight:bold;'>如果您收到這封郵件，表示 SMTP 郵件系統運作正常！</p>";
            
            $htmlBody = SmtpMailer::wrapHtml($body, $site_name);
            $test_result = $mailer->send($test_email, "【{$site_name}】測試郵件", $htmlBody);
            $smtp_log = $mailer->getLog();
        } else {
            $test_result = false;
            $smtp_log = ['SMTP 未設定，請先在「郵件設定」頁填入 SMTP 主機、帳號、密碼'];
        }
    }
}

// 讀取 SMTP 設定狀態（從檔案）
require_once __DIR__ . '/../smtp_config.php';
$smtp_settings = [
    'smtp_host' => defined('SMTP_HOST') ? SMTP_HOST : '',
    'smtp_port' => defined('SMTP_PORT') ? SMTP_PORT : '',
    'smtp_user' => defined('SMTP_USER') ? SMTP_USER : '',
    'smtp_pass' => defined('SMTP_PASS') ? SMTP_PASS : '',
    'smtp_from_name' => defined('SMTP_FROM_NAME') ? SMTP_FROM_NAME : '',
];

require_once '../includes/admin_header.php';
?>

<div class="max-w-4xl mx-auto">
    <h1 class="text-3xl font-black text-white flex items-center gap-4 mb-8">
        <div class="w-12 h-12 rounded-xl bg-gradient-to-tr from-purple-500 to-violet-600 flex items-center justify-center shadow-lg shadow-purple-500/30">
            <i class="fas fa-envelope text-2xl text-white"></i>
        </div>
        郵件系統測試
    </h1>
    
    <?php if ($test_result !== null): ?>
    <div class="mb-6 p-4 rounded-xl <?php echo $test_result ? 'bg-green-500/10 border border-green-500/20 text-green-400' : 'bg-red-500/10 border border-red-500/20 text-red-400'; ?>">
        <div class="flex items-center gap-2 font-bold text-lg mb-2">
            <i class="fas <?php echo $test_result ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
            <?php echo $test_result ? '發送成功！' : '發送失敗'; ?>
        </div>
        <?php if ($test_result): ?>
            <p>測試郵件已發送至 <strong><?php echo htmlspecialchars($test_email); ?></strong>，請檢查收件匣（包含垃圾郵件）。</p>
        <?php else: ?>
            <p>郵件發送失敗，請查看下方 SMTP 日誌。</p>
        <?php endif; ?>
    </div>
    
    <?php if (!empty($smtp_log)): ?>
    <div class="glass-card p-6 mb-6">
        <h2 class="text-lg font-bold text-white mb-4 flex items-center gap-2">
            <i class="fas fa-terminal text-slate-400"></i> SMTP 連線日誌
        </h2>
        <div class="bg-slate-900 rounded-lg p-4 font-mono text-xs space-y-1 max-h-96 overflow-y-auto">
            <?php foreach ($smtp_log as $line): ?>
            <p class="<?php echo strpos($line, '失敗') !== false || strpos($line, 'FAILED') !== false ? 'text-red-400' : (strpos($line, '成功') !== false || strpos($line, 'SUCCESS') !== false ? 'text-green-400' : 'text-slate-300'); ?>"><?php echo htmlspecialchars($line); ?></p>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
    <?php endif; ?>
    
    <!-- 測試表單 -->
    <div class="glass-card p-6 mb-6">
        <h2 class="text-xl font-bold text-white mb-4">發送測試郵件</h2>
        <form method="POST" class="space-y-4">
            <div>
                <label class="block text-sm text-slate-400 mb-2">收件人 Email</label>
                <input type="email" name="test_email" value="<?php echo htmlspecialchars($test_email); ?>" required 
                       class="w-full bg-slate-800 border border-white/10 rounded-xl px-4 py-3 text-white focus:border-accent focus:ring-1 focus:ring-accent transition-all"
                       placeholder="your@email.com">
            </div>
            <button type="submit" class="px-6 py-3 rounded-xl bg-accent hover:bg-accent/80 text-white font-bold transition-all">
                <i class="fas fa-paper-plane mr-2"></i>發送測試郵件
            </button>
        </form>
    </div>
    
    <!-- SMTP 設定狀態 -->
    <div class="glass-card p-6 mb-6">
        <h2 class="text-xl font-bold text-white mb-4">目前 SMTP 設定</h2>
        <div class="space-y-3">
            <?php 
            $config_items = [
                'smtp_host' => 'SMTP 主機',
                'smtp_port' => 'SMTP 埠號',
                'smtp_user' => 'SMTP 帳號',
                'smtp_pass' => 'SMTP 密碼',
                'smtp_from_name' => '寄件人名稱',
            ];
            foreach ($config_items as $key => $label): 
                $val = $smtp_settings[$key] ?? '';
                $display = $val;
                if ($key === 'smtp_pass' && $val) {
                    $display = str_repeat('•', min(strlen($val), 16));
                }
            ?>
            <div class="flex items-start gap-4 p-3 bg-slate-800/50 rounded-lg">
                <span class="text-slate-400 font-mono text-sm w-40 shrink-0"><?php echo $label; ?>:</span>
                <span class="font-mono text-sm break-all <?php echo $val ? 'text-white' : 'text-red-400'; ?>">
                    <?php echo $display ?: '(未設定)'; ?>
                </span>
            </div>
            <?php endforeach; ?>
        </div>
        <div class="mt-4">
            <a href="settings.php?tab=smtp" class="text-accent hover:underline text-sm">
                <i class="fas fa-cog mr-1"></i>前往郵件設定
            </a>
        </div>
    </div>
</div>

<?php require_once '../includes/admin_footer.php'; ?>
