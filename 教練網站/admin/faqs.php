<?php
require_once '../config.php';
requireRole('admin');

// 處理新增/編輯/刪除 FAQ
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add' || $action === 'edit') {
        $faq_id = isset($_POST['faq_id']) ? intval($_POST['faq_id']) : 0;
        $question = trim($_POST['question'] ?? '');
        $answer = trim($_POST['answer'] ?? '');
        $sort_order = intval($_POST['sort_order'] ?? 0);
        $is_pinned = isset($_POST['is_pinned']) ? 1 : 0;
        
        // 驗證：排序數值不可為負數
        if ($sort_order < 0) {
            $_SESSION['error'] = '排序數值不可為負數，請輸入 0 或正整數';
            header('Location: faqs.php');
            exit;
        }
        
        // 驗證必填欄位
        if (empty($question) || empty($answer)) {
            $_SESSION['error'] = '問題和回答都是必填欄位';
            header('Location: faqs.php');
            exit;
        }
        
        try {
            if ($action === 'add') {
                $stmt = $pdo->prepare("
                    INSERT INTO faqs (question, answer, sort_order, is_pinned, pinned_at, created_at) 
                    VALUES (?, ?, ?, ?, ?, NOW())
                ");
                $pinned_at = $is_pinned ? date('Y-m-d H:i:s') : null;
                $stmt->execute([$question, $answer, $sort_order, $is_pinned, $pinned_at]);
                $_SESSION['success'] = 'FAQ 已新增';
            } else {
                // When updating, update pinned_at if is_pinned changed to 1
                $stmt = $pdo->prepare("
                    UPDATE faqs 
                    SET question = ?, answer = ?, sort_order = ?, is_pinned = ?,
                        pinned_at = CASE WHEN ? = 1 THEN COALESCE(pinned_at, NOW()) ELSE NULL END
                    WHERE id = ?
                ");
                $stmt->execute([$question, $answer, $sort_order, $is_pinned, $is_pinned, $faq_id]);
                $_SESSION['success'] = 'FAQ 已更新';
            }
        } catch (PDOException $e) {
            $_SESSION['error'] = '操作失敗：' . $e->getMessage();
        }
        
        header('Location: faqs.php');
        exit;
    }
    
    if ($action === 'delete') {
        $faq_id = intval($_POST['faq_id']);
        try {
            $pdo->prepare("DELETE FROM faqs WHERE id = ?")->execute([$faq_id]);
            $_SESSION['success'] = 'FAQ 已刪除';
        } catch (PDOException $e) {
            $_SESSION['error'] = '刪除失敗：' . $e->getMessage();
        }
        header('Location: faqs.php');
        exit;
    }
}

// 取得編輯的 FAQ
$edit_faq = null;
if (isset($_GET['edit'])) {
    $edit_id = intval($_GET['edit']);
    $stmt = $pdo->prepare("SELECT * FROM faqs WHERE id = ?");
    $stmt->execute([$edit_id]);
    $edit_faq = $stmt->fetch();
}

// 分頁參數
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 15;
$offset = ($page - 1) * $per_page;

// 計算總筆數
$count_stmt = $pdo->query("SELECT COUNT(*) FROM faqs");
$total_records = $count_stmt->fetchColumn();
$total_pages = ceil($total_records / $per_page);

// 查詢 FAQ 列表（置頂的優先，然後按置頂時間越新越上面）
$stmt = $pdo->prepare("
    SELECT * FROM faqs 
    ORDER BY is_pinned DESC, pinned_at DESC, sort_order ASC, id DESC 
    LIMIT ? OFFSET ?
");
$stmt->execute([$per_page, $offset]);
$faqs = $stmt->fetchAll();

$page_title = 'FAQ 管理';
require_once '../includes/admin_header.php';
?>

<div class="min-h-screen bg-gradient-to-br from-slate-900 via-slate-800 to-slate-900 p-6">
    <div class="max-w-7xl mx-auto">
        <!-- 頁面標題 -->
        <div class="mb-8">
            <h1 class="text-3xl font-black text-white mb-2">
                <i class="fas fa-question-circle mr-3 text-purple-400"></i>FAQ 管理
            </h1>
            <p class="text-slate-400">管理常見問題，支援置頂和自訂排序</p>
        </div>

        <?php if (isset($_SESSION['success'])): ?>
        <div class="mb-6 p-4 bg-green-500/10 border border-green-500/20 rounded-xl text-green-400">
            <i class="fas fa-check-circle mr-2"></i><?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
        </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['error'])): ?>
        <div class="mb-6 p-4 bg-red-500/10 border border-red-500/20 rounded-xl text-red-400">
            <i class="fas fa-exclamation-circle mr-2"></i><?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
        </div>
        <?php endif; ?>

        <!-- 新增/編輯表單 -->
        <div class="glass-card p-6 mb-6">
            <h2 class="text-xl font-bold text-white mb-4">
                <?php echo $edit_faq ? '編輯 FAQ' : '新增 FAQ'; ?>
            </h2>
            
            <form method="POST" id="faqForm">
                <input type="hidden" name="action" value="<?php echo $edit_faq ? 'edit' : 'add'; ?>">
                <?php if ($edit_faq): ?>
                <input type="hidden" name="faq_id" value="<?php echo $edit_faq['id']; ?>">
                <?php endif; ?>
                
                <div class="grid md:grid-cols-2 gap-4 mb-4">
                    <div class="md:col-span-2">
                        <label class="block text-white font-bold mb-2">問題 *</label>
                        <input type="text" 
                               name="question" 
                               value="<?php echo htmlspecialchars($edit_faq['question'] ?? ''); ?>"
                               required
                               class="w-full bg-slate-900/80 border border-white/10 rounded-lg px-4 py-2 text-white"
                               placeholder="請輸入常見問題">
                    </div>
                    
                    <div class="md:col-span-2">
                        <label class="block text-white font-bold mb-2">回答 *</label>
                        <textarea name="answer" 
                                  rows="4"
                                  required
                                  class="w-full bg-slate-900/80 border border-white/10 rounded-lg px-4 py-2 text-white"
                                  placeholder="請輸入回答內容"><?php echo htmlspecialchars($edit_faq['answer'] ?? ''); ?></textarea>
                    </div>
                    
                    <div>
                        <label class="block text-white font-bold mb-2">排序順序</label>
                        <input type="number" 
                               name="sort_order" 
                               min="0" 
                               step="1"
                               value="<?php echo $edit_faq['sort_order'] ?? 0; ?>"
                               class="w-full bg-slate-900/80 border border-white/10 rounded-lg px-4 py-2 text-white">
                        <p class="text-xs text-slate-500 mt-1">
                            <i class="fas fa-info-circle mr-1"></i>
                            數值越小越靠前顯示，不可為負數
                        </p>
                    </div>
                    
                    <div class="flex items-center">
                        <label class="flex items-center gap-2 text-white cursor-pointer">
                            <input type="checkbox" 
                                   name="is_pinned" 
                                   value="1"
                                   <?php echo ($edit_faq['is_pinned'] ?? 0) ? 'checked' : ''; ?>
                                   class="w-5 h-5 rounded border-white/10 bg-slate-900/80">
                            <span class="font-bold">
                                <i class="fas fa-thumbtack mr-2 text-yellow-400"></i>置頂顯示
                            </span>
                        </label>
                    </div>
                </div>
                
                <div class="flex gap-3">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save mr-2"></i>
                        <?php echo $edit_faq ? '更新 FAQ' : '新增 FAQ'; ?>
                    </button>
                    <?php if ($edit_faq): ?>
                    <a href="faqs.php" class="btn bg-slate-700 hover:bg-slate-600">
                        <i class="fas fa-times mr-2"></i>取消編輯
                    </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- FAQ 列表 -->
        <div class="glass-card overflow-hidden">
            <div class="px-6 py-4 border-b border-white/10">
                <h2 class="text-xl font-bold text-white">FAQ 列表</h2>
                <p class="text-sm text-slate-400">共 <?php echo $total_records; ?> 筆</p>
            </div>
            
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-slate-800/50 border-b border-white/10">
                        <tr>
                            <th class="px-6 py-4 text-left text-xs font-bold text-slate-400 uppercase">問題</th>
                            <th class="px-6 py-4 text-center text-xs font-bold text-slate-400 uppercase">排序</th>
                            <th class="px-6 py-4 text-center text-xs font-bold text-slate-400 uppercase">狀態</th>
                            <th class="px-6 py-4 text-center text-xs font-bold text-slate-400 uppercase">操作</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        <?php foreach ($faqs as $faq): ?>
                        <tr class="hover:bg-white/5 transition-colors">
                            <td class="px-6 py-4">
                                <div class="flex items-start gap-3">
                                    <?php if ($faq['is_pinned']): ?>
                                    <i class="fas fa-thumbtack text-yellow-400 mt-1"></i>
                                    <?php endif; ?>
                                    <div>
                                        <div class="font-bold text-white mb-1">
                                            <?php echo htmlspecialchars($faq['question']); ?>
                                        </div>
                                        <div class="text-sm text-slate-400 line-clamp-2">
                                            <?php echo htmlspecialchars($faq['answer']); ?>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-4 text-center">
                                <span class="px-3 py-1 rounded-full bg-blue-500/20 text-blue-400 text-sm font-bold">
                                    <?php echo $faq['sort_order']; ?>
                                </span>
                            </td>
                            <td class="px-6 py-4 text-center">
                                <?php if ($faq['is_pinned']): ?>
                                <span class="px-3 py-1 rounded-full bg-yellow-500/20 text-yellow-400 text-xs font-bold">
                                    <i class="fas fa-thumbtack mr-1"></i>置頂
                                </span>
                                <?php else: ?>
                                <span class="px-3 py-1 rounded-full bg-slate-500/20 text-slate-400 text-xs font-bold">
                                    一般
                                </span>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4">
                                <div class="flex items-center justify-center gap-2">
                                    <a href="?edit=<?php echo $faq['id']; ?>" 
                                       class="px-3 py-1 rounded-lg bg-blue-500/20 hover:bg-blue-500/30 text-blue-400 text-sm transition-all"
                                       title="編輯">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <form method="POST" class="inline" onsubmit="return confirm('確定要刪除此 FAQ 嗎？');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="faq_id" value="<?php echo $faq['id']; ?>">
                                        <button type="submit" 
                                                class="px-3 py-1 rounded-lg bg-red-500/20 hover:bg-red-500/30 text-red-400 text-sm transition-all"
                                                title="刪除">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        
                        <?php if (empty($faqs)): ?>
                        <tr>
                            <td colspan="4" class="px-6 py-12 text-center text-slate-500">
                                <i class="fas fa-question-circle text-4xl mb-4"></i>
                                <div>尚無 FAQ，請新增第一筆</div>
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 分頁導航 -->
        <?php if ($total_pages > 1): ?>
        <div class="mt-6 flex justify-center">
            <div class="flex items-center gap-2">
                <?php if ($page > 1): ?>
                <a href="?page=<?php echo $page - 1; ?>" 
                   class="px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-white transition-all">
                    <i class="fas fa-chevron-left"></i>
                </a>
                <?php endif; ?>
                
                <?php
                $start_page = max(1, $page - 2);
                $end_page = min($total_pages, $page + 2);
                
                for ($i = $start_page; $i <= $end_page; $i++): ?>
                <a href="?page=<?php echo $i; ?>" 
                   class="px-4 py-2 rounded-lg transition-all <?php echo $i == $page ? 'bg-accent text-white' : 'bg-slate-800 hover:bg-slate-700 text-white'; ?>">
                    <?php echo $i; ?>
                </a>
                <?php endfor; ?>
                
                <?php if ($page < $total_pages): ?>
                <a href="?page=<?php echo $page + 1; ?>" 
                   class="px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-white transition-all">
                    <i class="fas fa-chevron-right"></i>
                </a>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="text-center mt-4 text-sm text-slate-500">
            顯示第 <?php echo $offset + 1; ?> - <?php echo min($offset + $per_page, $total_records); ?> 筆，共 <?php echo $total_records; ?> 筆
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
// JavaScript 驗證
document.getElementById('faqForm').addEventListener('submit', function(e) {
    const sortOrder = document.querySelector('[name="sort_order"]').value;
    
    if (sortOrder < 0) {
        e.preventDefault();
        alert('排序數值不可為負數，請輸入 0 或正整數');
        return false;
    }
    
    if (!Number.isInteger(parseFloat(sortOrder))) {
        e.preventDefault();
        alert('排序數值必須為整數');
        return false;
    }
});
</script>

<?php require_once '../includes/footer.php'; ?>
