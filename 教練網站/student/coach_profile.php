<?php
require_once '../config.php';
requireRole('student');

$coach_id = intval($_GET['id'] ?? 0);
if (!$coach_id) { header('Location: booking.php'); exit; }

$stmt = $pdo->prepare("
    SELECT u.id, u.name, u.nickname, u.name_en, u.avatar, u.email, u.phone, u.highest_education, u.social_media,
           cp.bio, cp.specialty, cp.achievements, cp.certifications, cp.certification_images,
           cp.coach_level, cp.base_hourly_rate, cp.years_experience, cp.available_regions, cp.profile_image
    FROM users u
    LEFT JOIN coach_profiles cp ON u.id = cp.user_id
    WHERE u.id = ? AND u.role = 'coach' AND u.is_active = 1
");
$stmt->execute([$coach_id]);
$coach = $stmt->fetch();

if (!$coach) { header('Location: booking.php'); exit; }

$display_name = $coach['nickname'] ?: $coach['name'];
$real_name = $coach['name'];
$level_label = $coach['coach_level'] ?? '教練';
$cert_images = json_decode($coach['certification_images'] ?? '[]', true) ?: [];
$social = json_decode($coach['social_media'] ?? '{}', true) ?: [];

// 取得該教練近期可預約的時段數
$avail_stmt = $pdo->prepare("SELECT COUNT(*) FROM schedules WHERE coach_id = ? AND status = 'open' AND start_time > NOW()");
$avail_stmt->execute([$coach_id]);
$available_count = $avail_stmt->fetchColumn();

// 檢查學員是否有與此教練的「未來且已確認」預約（每次都即時判斷，過期即隱藏）
$student_id = $_SESSION['user_id'];
$confirmed_stmt = $pdo->prepare("
    SELECT COUNT(*) FROM bookings b
    JOIN schedules s ON b.schedule_id = s.id
    WHERE b.student_id = ? AND s.coach_id = ? AND b.status = 'confirmed' AND s.start_time > NOW()
");
$confirmed_stmt->execute([$student_id, $coach_id]);
$has_confirmed_booking = $confirmed_stmt->fetchColumn() > 0;

$page_title = $display_name . ' - 教練資訊';
require_once '../includes/header.php';
?>

<div class="container py-12 max-w-4xl" x-data="{ showCertImage: false, certImageUrl: '' }">
    <!-- 返回 -->
    <a href="booking.php" class="inline-flex items-center gap-2 text-slate-400 hover:text-white mb-6 transition-colors text-sm">
        <i class="fas fa-arrow-left"></i>返回預約課程
    </a>

    <!-- 主卡片 -->
    <div class="glass-card overflow-hidden rounded-2xl">
        <!-- 頂部橫幅 -->
        <div class="relative h-40 bg-gradient-to-r from-accent/20 via-emerald-600/10 to-teal-500/20 overflow-hidden">
            <div class="absolute inset-0 bg-[url('data:image/svg+xml,%3Csvg%20width%3D%2260%22%20height%3D%2260%22%20viewBox%3D%220%200%2060%2060%22%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%3E%3Cg%20fill%3D%22none%22%20fill-rule%3D%22evenodd%22%3E%3Cg%20fill%3D%22%2310b981%22%20fill-opacity%3D%220.05%22%3E%3Cpath%20d%3D%22M36%2034v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6%2034v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6%204V0H4v4H0v2h4v4h2V6h4V4H6z%22%2F%3E%3C%2Fg%3E%3C%2Fg%3E%3C%2Fsvg%3E')] opacity-50"></div>
        </div>

        <!-- 頭像與基本資料 -->
        <div class="px-8 pb-8">
            <div class="flex flex-col md:flex-row gap-6 -mt-16 relative">
                <!-- 頭像 -->
                <div class="flex-shrink-0">
                    <?php if ($coach['avatar']): ?>
                        <img src="/assets/images/<?php echo htmlspecialchars($coach['avatar']); ?>" class="w-28 h-28 rounded-2xl object-cover border-4 border-slate-800 shadow-xl">
                    <?php else: ?>
                        <div class="w-28 h-28 rounded-2xl bg-slate-700 flex items-center justify-center border-4 border-slate-800 shadow-xl">
                            <i class="fas fa-user text-4xl text-slate-500"></i>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- 名字與標籤 -->
                <div class="flex-1 pt-4 md:pt-8">
                    <div class="flex flex-col md:flex-row md:items-center gap-3">
                        <div>
                            <h1 class="text-3xl font-bold text-white"><?php echo htmlspecialchars($display_name); ?></h1>
                            <?php if ($coach['nickname'] && $coach['name'] && $coach['nickname'] !== $coach['name']): ?>
                                <p class="text-slate-400 text-sm mt-0.5"><?php echo htmlspecialchars($real_name); ?><?php if ($coach['name_en']): ?> / <?php echo htmlspecialchars($coach['name_en']); ?><?php endif; ?></p>
                            <?php elseif ($coach['name_en']): ?>
                                <p class="text-slate-400 text-sm mt-0.5"><?php echo htmlspecialchars($coach['name_en']); ?></p>
                            <?php endif; ?>
                        </div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="px-3 py-1 rounded-full text-xs font-bold bg-accent/20 text-accent border border-accent/20"><?php echo $level_label; ?></span>
                            <?php if ($coach['years_experience']): ?>
                            <span class="px-3 py-1 rounded-full text-xs font-bold bg-blue-500/20 text-blue-400 border border-blue-500/20"><?php echo $coach['years_experience']; ?> 年經驗</span>
                            <?php endif; ?>
                            <?php if ($available_count > 0): ?>
                            <span class="px-3 py-1 rounded-full text-xs font-bold bg-emerald-500/20 text-emerald-400 border border-emerald-500/20"><i class="fas fa-circle text-[6px] mr-1 animate-pulse"></i><?php echo $available_count; ?> 個可預約時段</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($coach['specialty']): ?>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <?php foreach (explode(',', $coach['specialty']) as $sp): $sp = trim($sp); if (!$sp) continue; ?>
                        <span class="px-2.5 py-1 rounded-lg bg-slate-700/50 text-slate-300 text-xs"><?php echo htmlspecialchars($sp); ?></span>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- 預約按鈕 -->
                <div class="md:pt-8 flex-shrink-0">
                    <a href="booking.php?coach=<?php echo $coach_id; ?>" class="btn btn-primary px-6 py-3">
                        <i class="fas fa-calendar-plus mr-2"></i>預約課程
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- 詳細資料區 -->
    <div class="grid md:grid-cols-3 gap-6 mt-6">
        <!-- 左欄：簡介 + 成就 -->
        <div class="md:col-span-2 space-y-6">
            <?php if ($coach['bio']): ?>
            <div class="glass-card p-6 rounded-2xl">
                <h3 class="text-white font-bold mb-3 flex items-center gap-2"><i class="fas fa-user-circle text-accent"></i>關於我</h3>
                <?php if ($has_confirmed_booking): ?>
                <p class="text-slate-300 leading-relaxed whitespace-pre-line"><?php echo htmlspecialchars($coach['bio']); ?></p>
                <?php else: ?>
                <div class="text-center py-6">
                    <i class="fas fa-lock text-2xl text-slate-600 mb-2"></i>
                    <p class="text-slate-500 text-sm">教練確認課程後即可查看詳細介紹</p>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if ($coach['achievements']): ?>
            <div class="glass-card p-6 rounded-2xl">
                <h3 class="text-white font-bold mb-3 flex items-center gap-2"><i class="fas fa-trophy text-amber-400"></i>歷年成就</h3>
                <p class="text-slate-300 leading-relaxed whitespace-pre-line"><?php echo htmlspecialchars($coach['achievements']); ?></p>
            </div>
            <?php endif; ?>

            <?php if ($coach['certifications']): ?>
            <div class="glass-card p-6 rounded-2xl">
                <h3 class="text-white font-bold mb-3 flex items-center gap-2"><i class="fas fa-certificate text-blue-400"></i>專業證照</h3>
                <p class="text-slate-300 leading-relaxed mb-4"><?php echo htmlspecialchars($coach['certifications']); ?></p>
                <?php if (!empty($cert_images)): ?>
                <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
                    <?php foreach ($cert_images as $ci): ?>
                    <img src="/assets/images/<?php echo htmlspecialchars($ci); ?>" 
                         class="rounded-xl border border-white/10 cursor-pointer hover:border-accent/50 transition-colors object-cover h-32 w-full"
                         @click="certImageUrl = '/assets/images/<?php echo htmlspecialchars($ci); ?>'; showCertImage = true">
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- 右欄：聯絡 + 資訊卡 -->
        <div class="space-y-6">
            <div class="glass-card p-6 rounded-2xl space-y-4">
                <h3 class="text-white font-bold flex items-center gap-2"><i class="fas fa-id-card text-accent"></i>聯絡方式</h3>
                <?php if ($has_confirmed_booking): ?>
                <?php if ($coach['phone']): ?>
                <a href="tel:<?php echo htmlspecialchars($coach['phone']); ?>" class="flex items-center gap-3 p-3 rounded-xl bg-slate-800/50 hover:bg-slate-700/50 transition-colors group">
                    <div class="w-9 h-9 rounded-lg bg-accent/20 flex items-center justify-center text-accent"><i class="fas fa-phone"></i></div>
                    <div>
                        <div class="text-xs text-slate-500">電話</div>
                        <div class="text-white text-sm group-hover:text-accent transition-colors"><?php echo htmlspecialchars($coach['phone']); ?></div>
                    </div>
                </a>
                <?php endif; ?>
                <?php if ($coach['email']): ?>
                <a href="mailto:<?php echo htmlspecialchars($coach['email']); ?>" class="flex items-center gap-3 p-3 rounded-xl bg-slate-800/50 hover:bg-slate-700/50 transition-colors group">
                    <div class="w-9 h-9 rounded-lg bg-blue-500/20 flex items-center justify-center text-blue-400"><i class="fas fa-envelope"></i></div>
                    <div>
                        <div class="text-xs text-slate-500">Email</div>
                        <div class="text-white text-sm group-hover:text-blue-400 transition-colors truncate"><?php echo htmlspecialchars($coach['email']); ?></div>
                    </div>
                </a>
                <?php endif; ?>

                <?php if (!empty($social)): ?>
                <div class="flex gap-2 pt-2">
                    <?php if (!empty($social['facebook'])): ?>
                    <a href="<?php echo htmlspecialchars($social['facebook']); ?>" target="_blank" class="w-9 h-9 rounded-lg bg-blue-600/20 text-blue-400 flex items-center justify-center hover:bg-blue-600/40 transition-colors"><i class="fab fa-facebook-f"></i></a>
                    <?php endif; ?>
                    <?php if (!empty($social['instagram'])): ?>
                    <a href="<?php echo htmlspecialchars($social['instagram']); ?>" target="_blank" class="w-9 h-9 rounded-lg bg-pink-500/20 text-pink-400 flex items-center justify-center hover:bg-pink-500/40 transition-colors"><i class="fab fa-instagram"></i></a>
                    <?php endif; ?>
                    <?php if (!empty($social['youtube'])): ?>
                    <a href="<?php echo htmlspecialchars($social['youtube']); ?>" target="_blank" class="w-9 h-9 rounded-lg bg-red-500/20 text-red-400 flex items-center justify-center hover:bg-red-500/40 transition-colors"><i class="fab fa-youtube"></i></a>
                    <?php endif; ?>
                    <?php if (!empty($social['line'])): ?>
                    <span class="w-9 h-9 rounded-lg bg-green-500/20 text-green-400 flex items-center justify-center" title="LINE: <?php echo htmlspecialchars($social['line']); ?>"><i class="fab fa-line"></i></span>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                <?php else: ?>
                <div class="text-center py-6">
                    <i class="fas fa-lock text-2xl text-slate-600 mb-2"></i>
                    <p class="text-slate-500 text-sm">教練確認課程後即可查看聯絡方式</p>
                </div>
                <?php endif; ?>
            </div>

            <div class="glass-card p-6 rounded-2xl space-y-3">
                <h3 class="text-white font-bold flex items-center gap-2"><i class="fas fa-info-circle text-accent"></i>基本資訊</h3>
                <?php if ($coach['highest_education']): ?>
                <div class="flex items-center justify-between text-sm">
                    <span class="text-slate-500">學歷</span>
                    <span class="text-slate-300"><?php echo htmlspecialchars($coach['highest_education']); ?></span>
                </div>
                <?php endif; ?>
                <div class="flex items-center justify-between text-sm">
                    <span class="text-slate-500">教練等級</span>
                    <span class="text-accent font-bold"><?php echo $level_label; ?></span>
                </div>
                <?php if ($coach['years_experience']): ?>
                <div class="flex items-center justify-between text-sm">
                    <span class="text-slate-500">教學年資</span>
                    <span class="text-slate-300"><?php echo $coach['years_experience']; ?> 年</span>
                </div>
                <?php endif; ?>
                <?php if ($coach['base_hourly_rate']): ?>
                <div class="flex items-center justify-between text-sm">
                    <span class="text-slate-500">授課費用</span>
                    <span class="text-white font-bold">NT$ <?php echo number_format($coach['base_hourly_rate']); ?>/hr</span>
                </div>
                <?php endif; ?>
            </div>

            <?php if ($available_count > 0): ?>
            <a href="booking.php?coach=<?php echo $coach_id; ?>" class="block w-full py-4 rounded-2xl bg-gradient-to-r from-accent to-emerald-600 text-white font-bold text-center shadow-lg shadow-accent/30 hover:shadow-accent/50 hover:-translate-y-0.5 transition-all">
                <i class="fas fa-calendar-plus mr-2"></i>查看可預約時段
            </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- 證照大圖 -->
    <div x-show="showCertImage" x-cloak class="fixed inset-0 z-[100] flex items-center justify-center p-4" @click="showCertImage = false" @keydown.escape.window="showCertImage = false">
        <div class="absolute inset-0 bg-black/90 backdrop-blur-sm"></div>
        <img :src="certImageUrl" class="relative max-w-full max-h-[85vh] rounded-xl shadow-2xl">
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
