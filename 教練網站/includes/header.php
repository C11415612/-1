<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?php echo defined('SITE_NAME') ? SITE_NAME : '風行網球 Fashion Tennis'; ?></title>
    
    <link rel="icon" href="data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>🎾</text></svg>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;800&family=Noto+Sans+TC:wght@300;400;500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: '#0f172a',
                        'primary-light': '#1e293b',
                        accent: '#10b981',
                    },
                    fontFamily: { sans: ['Inter', 'Noto Sans TC', 'sans-serif'] },
                    boxShadow: { 'neon': '0 0 20px rgba(16, 185, 129, 0.5)' }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="/assets/css/style.css">
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>[x-cloak] { display: none !important; }</style>
</head>
<body x-data="{ mobileMenuOpen: false, scrolled: false }" 
      @scroll.window="scrolled = (window.pageYOffset > 20)"
      class="antialiased text-slate-200 bg-primary selection:bg-accent selection:text-white pb-20 md:pb-0">

<header :class="scrolled ? 'bg-slate-900/95 backdrop-blur-xl shadow-2xl shadow-black/20 border-b border-white/5 py-3' : 'bg-transparent py-5'" 
        class="fixed w-full top-0 z-50 transition-all duration-500">
    <div class="container mx-auto px-6 flex justify-between items-center">
        <a href="/" class="flex items-center gap-3 group relative z-50">
            <img src="https://www.mit-machining.com/store_image/jtzstennis/L173494272836.png" 
                 alt="風行網球" 
                 class="h-10 md:h-12 w-auto group-hover:scale-105 transition-transform duration-300"
                 :class="scrolled ? 'h-9 md:h-10' : ''">
        </a>

        <?php 
        // 載入通知數量
        $__notif_count = 0;
        if (isLoggedIn() && in_array($_SESSION['role'], ['student', 'coach']) && function_exists('getUnreadNotificationCount')) {
            $__notif_count = getUnreadNotificationCount($_SESSION['user_id']);
        }
        // 載入學員待簽到數量 + 教練待確認邀請數量
        $__signin_count = 0;
        $__invite_count = 0;
        if (isLoggedIn() && isset($pdo)) {
            try {
                if ($_SESSION['role'] === 'student') {
                    $__s = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE student_id = ? AND status = 'pending_signin'");
                    $__s->execute([$_SESSION['user_id']]);
                    $__signin_count = (int)$__s->fetchColumn();
                    // 教練邀請待學員同意
                    $__i = $pdo->prepare("SELECT COUNT(*) FROM schedules WHERE invited_student_id = ? AND status = 'invited'");
                    $__i->execute([$_SESSION['user_id']]);
                    $__invite_count = (int)$__i->fetchColumn();
                }
            } catch (Exception $e) {}
        }
        ?>
        <nav class="hidden md:flex items-center gap-4">
            <?php if (isLoggedIn()): ?>
                <?php if ($_SESSION['role'] == 'student'): ?>
                    <a href="/student/booking.php" class="nav-link">智能預約</a>
                    <a href="/student/calendar.php" class="nav-link">課程日曆</a>
                    <a href="/student/history.php" class="nav-link">上課紀錄</a>
                    <a href="/student/buy_package.php" class="nav-link">點數儲值</a>
                    <?php if ($__signin_count > 0): ?>
                    <a href="/student/signin.php" class="nav-link text-amber-400 hover:text-amber-300 relative">
                        <i class="fas fa-clipboard-check mr-1"></i>待簽到
                        <span class="absolute -top-1 -right-1 w-4 h-4 bg-red-500 rounded-full text-[10px] text-white font-bold flex items-center justify-center"><?php echo $__signin_count; ?></span>
                    </a>
                    <?php endif; ?>
                    <?php if ($__invite_count > 0): ?>
                    <a href="/student/invites.php" class="nav-link text-blue-400 hover:text-blue-300 relative">
                        <i class="fas fa-envelope-open-text mr-1"></i>教練邀請
                        <span class="absolute -top-1 -right-1 w-4 h-4 bg-red-500 rounded-full text-[10px] text-white font-bold flex items-center justify-center"><?php echo $__invite_count; ?></span>
                    </a>
                    <?php endif; ?>
                    <a href="/student/support.php" class="nav-link text-green-400 hover:text-green-300"><i class="fas fa-headset mr-1"></i>客服</a>
                    
                    <a href="/student/notifications.php" class="nav-link relative">
                        <i class="fas fa-bell"></i>
                        <?php if ($__notif_count > 0): ?>
                        <span class="absolute -top-1 -right-1 w-4 h-4 bg-red-500 rounded-full text-[10px] text-white font-bold flex items-center justify-center"><?php echo $__notif_count > 9 ? '9+' : $__notif_count; ?></span>
                        <?php endif; ?>
                    </a>
                    
                    <div class="relative ml-2" x-data="{ open: false }">
                        <button @click="open = !open" @click.outside="open = false" class="flex items-center gap-3 px-3 py-1.5 rounded-full bg-white/5 hover:bg-white/10 border border-white/10 transition-all">
                            <?php 
                                $avatar = isset($_SESSION['avatar']) && !empty($_SESSION['avatar']) ? '/assets/images/'.basename($_SESSION['avatar']) : 'https://ui-avatars.com/api/?name='.urlencode($_SESSION['name']); 
                            ?>
                            <img src="<?php echo $avatar; ?>" class="w-8 h-8 rounded-full object-cover border border-white/20">
                            <div class="text-left leading-tight hidden lg:block">
                                <div class="text-xs font-bold text-white"><?php echo htmlspecialchars($_SESSION['name']); ?></div>
                                <div class="text-[10px] text-accent">ID: <?php echo $_SESSION['user_id']; ?></div>
                            </div>
                            <i class="fas fa-chevron-down text-[10px] text-slate-400 ml-1"></i>
                        </button>
                        <div x-show="open" x-transition class="absolute right-0 mt-2 w-48 bg-primary-light border border-white/10 rounded-xl shadow-2xl overflow-hidden py-1 z-50">
                            <a href="/student/profile.php" class="block px-4 py-2 text-sm text-slate-300 hover:bg-white/5 hover:text-white"><i class="fas fa-user mr-2"></i>個人檔案</a>
                            <a href="/student/my_orders.php" class="block px-4 py-2 text-sm text-slate-300 hover:bg-white/5 hover:text-white"><i class="fas fa-receipt mr-2"></i>交易紀錄</a>
                            <hr class="border-white/10 my-1">
                            <a href="/logout.php" class="block px-4 py-2 text-sm text-red-400 hover:bg-white/5"><i class="fas fa-sign-out-alt mr-2"></i>登出</a>
                        </div>
                    </div>

                <?php elseif ($_SESSION['role'] == 'coach'): ?>
                    <a href="/coach/calendar.php" class="nav-link">課程日曆</a>
                    <a href="/coach/schedule.php" class="nav-link">排程管理</a>
                    <a href="/coach/invite.php" class="nav-link">邀請學員</a>
                    <a href="/coach/history.php" class="nav-link">課程紀錄</a>
                    <a href="/coach/class_exec.php" class="nav-link">課程執行</a>
                    <a href="/coach/profile.php" class="nav-link">專業檔案</a>
                    <a href="/coach/notifications.php" class="nav-link relative">
                        <i class="fas fa-bell"></i>
                        <?php if ($__notif_count > 0): ?>
                        <span class="absolute -top-1 -right-1 w-4 h-4 bg-red-500 rounded-full text-[10px] text-white font-bold flex items-center justify-center"><?php echo $__notif_count > 9 ? '9+' : $__notif_count; ?></span>
                        <?php endif; ?>
                    </a>
                    <a href="/logout.php" class="btn-outline ml-4 px-4 py-1.5 text-xs">登出</a>
                <?php elseif ($_SESSION['role'] == 'admin'): ?>
                    <a href="/admin/verify_payment.php" class="nav-link">訂單審核</a>
                    <a href="/admin/class_records.php" class="nav-link"><i class="fas fa-file-signature mr-1"></i>課程紀錄</a>
                    <a href="/admin/revenue.php" class="nav-link"><i class="fas fa-chart-bar mr-1"></i>營收管理</a>
                    <a href="/admin/settings.php" class="btn-primary ml-4 px-4 py-1.5 text-xs rounded-lg shadow-neon">總控台</a>
                    <a href="/logout.php" class="nav-link text-red-400 text-xs ml-2">登出</a>
                <?php endif; ?>
            <?php else: ?>
                <a href="/login.php" class="nav-link hover:text-white">登入</a>
                <a href="https://forms.gle/GmogtCUekBRXB6cL9" target="_blank" class="ml-2 px-5 py-2.5 text-sm font-bold rounded-xl bg-gradient-to-r from-green-500 to-emerald-600 text-white shadow-lg shadow-green-500/25 hover:shadow-green-500/40 hover:scale-105 transition-all">
                    <i class="fas fa-edit mr-1"></i>立即報名
                </a>
            <?php endif; ?>
        </nav>

        <button @click="mobileMenuOpen = !mobileMenuOpen" class="md:hidden text-white text-2xl relative z-50 focus:outline-none">
            <div class="w-6 h-6 flex flex-col justify-center gap-1.5">
                <span class="block w-full h-0.5 bg-white transition-all duration-300" :class="mobileMenuOpen ? 'rotate-45 translate-y-2' : ''"></span>
                <span class="block w-full h-0.5 bg-white transition-all duration-300" :class="mobileMenuOpen ? 'opacity-0' : ''"></span>
                <span class="block w-full h-0.5 bg-white transition-all duration-300" :class="mobileMenuOpen ? '-rotate-45 -translate-y-2' : ''"></span>
            </div>
        </button>
    </div>

    <div x-show="mobileMenuOpen" 
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 translate-x-full"
         x-transition:enter-end="opacity-100 translate-x-0"
         class="fixed inset-0 bg-primary/98 backdrop-blur-xl z-40 flex flex-col pt-24 px-8 pb-8 md:hidden overflow-y-auto">
        
        <?php if (isLoggedIn()): ?>
            <div class="flex items-center gap-4 mb-8 p-4 bg-white/5 rounded-2xl border border-white/5">
                <?php 
                    $avatarMobile = isset($_SESSION['avatar']) && !empty($_SESSION['avatar']) ? '/assets/images/'.basename($_SESSION['avatar']) : 'https://ui-avatars.com/api/?name='.urlencode($_SESSION['name']); 
                ?>
                <img src="<?php echo $avatarMobile; ?>" class="w-12 h-12 rounded-full object-cover">
                <div>
                    <div class="text-white font-bold text-lg"><?php echo htmlspecialchars($_SESSION['name']); ?></div>
                    <div class="text-accent text-xs font-bold uppercase tracking-wider">ID: <?php echo $_SESSION['user_id']; ?></div>
                </div>
            </div>

            <nav class="flex flex-col gap-4 text-lg">
                <?php if ($_SESSION['role'] == 'student'): ?>
                    <a href="/student/booking.php" class="mobile-nav-item"><i class="fas fa-calendar-alt w-8 text-center"></i> 智能預約</a>
                    <a href="/student/calendar.php" class="mobile-nav-item"><i class="fas fa-calendar-week w-8 text-center"></i> 課程日曆</a>
                    <?php if ($__signin_count > 0): ?>
                    <a href="/student/signin.php" class="mobile-nav-item text-amber-400"><i class="fas fa-clipboard-check w-8 text-center"></i> 待簽到 <span class="ml-2 px-2 py-0.5 bg-red-500 rounded-full text-xs text-white font-bold"><?php echo $__signin_count; ?></span></a>
                    <?php endif; ?>
                    <?php if ($__invite_count > 0): ?>
                    <a href="/student/invites.php" class="mobile-nav-item text-blue-400"><i class="fas fa-envelope-open-text w-8 text-center"></i> 教練邀請 <span class="ml-2 px-2 py-0.5 bg-red-500 rounded-full text-xs text-white font-bold"><?php echo $__invite_count; ?></span></a>
                    <?php endif; ?>
                    <a href="/student/buy_package.php" class="mobile-nav-item"><i class="fas fa-coins w-8 text-center"></i> 點數儲值</a>
                    <a href="/student/history.php" class="mobile-nav-item"><i class="fas fa-history w-8 text-center"></i> 上課紀錄</a>
                    <a href="/student/my_orders.php" class="mobile-nav-item"><i class="fas fa-receipt w-8 text-center"></i> 交易紀錄</a>
                    <a href="/student/profile.php" class="mobile-nav-item"><i class="fas fa-user-circle w-8 text-center"></i> 個人檔案</a>
                    <a href="/student/notifications.php" class="mobile-nav-item relative"><i class="fas fa-bell w-8 text-center"></i> 通知<?php if ($__notif_count > 0): ?><span class="ml-2 px-2 py-0.5 bg-red-500 rounded-full text-xs text-white font-bold"><?php echo $__notif_count; ?></span><?php endif; ?></a>
                    <a href="/student/support.php" class="mobile-nav-item text-green-400"><i class="fas fa-headset w-8 text-center"></i> 客服中心</a>
                <?php elseif ($_SESSION['role'] == 'coach'): ?>
                    <a href="/coach/calendar.php" class="mobile-nav-item"><i class="fas fa-calendar-alt w-8 text-center"></i> 課程日曆</a>
                    <a href="/coach/schedule.php" class="mobile-nav-item"><i class="fas fa-clock w-8 text-center"></i> 排程管理</a>
                    <a href="/coach/invite.php" class="mobile-nav-item"><i class="fas fa-paper-plane w-8 text-center"></i> 邀請學員</a>
                    <a href="/coach/history.php" class="mobile-nav-item"><i class="fas fa-history w-8 text-center"></i> 課程紀錄</a>
                    <a href="/coach/class_exec.php" class="mobile-nav-item"><i class="fas fa-check-circle w-8 text-center"></i> 課程執行</a>
                    <a href="/coach/profile.php" class="mobile-nav-item"><i class="fas fa-id-card w-8 text-center"></i> 專業檔案</a>
                    <a href="/coach/notifications.php" class="mobile-nav-item relative"><i class="fas fa-bell w-8 text-center"></i> 通知<?php if ($__notif_count > 0): ?><span class="ml-2 px-2 py-0.5 bg-red-500 rounded-full text-xs text-white font-bold"><?php echo $__notif_count; ?></span><?php endif; ?></a>
                <?php elseif ($_SESSION['role'] == 'admin'): ?>
                    <a href="/admin/verify_payment.php" class="mobile-nav-item"><i class="fas fa-file-invoice-dollar w-8 text-center"></i> 訂單審核</a>
                    <a href="/admin/class_records.php" class="mobile-nav-item"><i class="fas fa-file-signature w-8 text-center"></i> 課程紀錄</a>
                    <a href="/admin/revenue.php" class="mobile-nav-item"><i class="fas fa-chart-bar w-8 text-center"></i> 營收管理</a>
                    <a href="/admin/finance.php" class="mobile-nav-item"><i class="fas fa-chart-pie w-8 text-center"></i> 財務報表</a>
                    <a href="/admin/settings.php" class="mobile-nav-item"><i class="fas fa-sliders-h w-8 text-center"></i> 系統設定</a>
                <?php endif; ?>
                
                <hr class="border-white/10 my-2">
                <a href="/logout.php" class="mobile-nav-item text-red-400"><i class="fas fa-sign-out-alt w-8 text-center"></i> 登出</a>
            </nav>
        <?php else: ?>
            <div class="flex flex-col gap-4 mt-8">
                <a href="https://forms.gle/GmogtCUekBRXB6cL9" target="_blank" class="flex items-center justify-center gap-3 w-full py-4 rounded-2xl bg-gradient-to-r from-green-500 to-emerald-600 text-white font-bold shadow-lg shadow-green-500/25">
                    <i class="fas fa-edit"></i> 立即報名
                </a>
                                <div class="grid grid-cols-2 gap-3">
                    <a href="/login.php" class="flex items-center justify-center gap-2 py-3 rounded-xl bg-slate-800/50 border border-white/10 text-slate-300 font-medium">
                        <i class="fas fa-sign-in-alt"></i> 登入
                    </a>
                    <a href="tel:0981881799" class="flex items-center justify-center gap-2 py-3 rounded-xl bg-slate-800/50 border border-white/10 text-slate-300 font-medium">
                        <i class="fas fa-phone"></i> 電話
                    </a>
                </div>
            </div>
        <?php endif; ?>
    </div>
</header>

<main class="min-h-screen pt-24 pb-12">
