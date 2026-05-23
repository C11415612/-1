<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?php echo $page_title ?? '管理後台'; ?> - <?php echo defined('SITE_NAME') ? SITE_NAME : '風行網球'; ?></title>
    
    <link rel="icon" href="data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>🎾</text></svg>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&family=Noto+Sans+TC:wght@300;400;500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: '#0a0f1a',
                        'primary-light': '#141c2e',
                        accent: '#10b981',
                        'sidebar': '#0d1321',
                        'sidebar-hover': '#1a2744',
                    },
                    fontFamily: { sans: ['Inter', 'Noto Sans TC', 'sans-serif'] },
                }
            }
        }
    </script>
    <link rel="stylesheet" href="/assets/css/style.css">
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>
        [x-cloak] { display: none !important; }
        
        /* 側邊欄連結樣式 */
        .sidebar-link {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 16px;
            border-radius: 12px;
            color: #64748b;
            font-weight: 500;
            font-size: 14px;
            transition: all 0.2s ease;
            position: relative;
            margin-bottom: 4px;
        }
        .sidebar-link:hover {
            color: #e2e8f0;
            background: linear-gradient(135deg, rgba(255,255,255,0.05) 0%, rgba(255,255,255,0.02) 100%);
        }
        .sidebar-link.active {
            color: #10b981;
            background: linear-gradient(135deg, rgba(16,185,129,0.15) 0%, rgba(16,185,129,0.05) 100%);
            border-left: 3px solid #10b981;
            padding-left: 13px;
        }
        .sidebar-link.active i {
            color: #10b981;
        }
        .sidebar-link i {
            width: 20px;
            text-align: center;
            font-size: 16px;
        }
        
        /* 自定義滾動條 */
        ::-webkit-scrollbar { width: 5px; height: 5px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: rgba(100,116,139,0.3); border-radius: 10px; }
        ::-webkit-scrollbar-thumb:hover { background: rgba(100,116,139,0.5); }
        
        /* 玻璃效果 */
        .glass-sidebar {
            background: linear-gradient(180deg, rgba(13,19,33,0.98) 0%, rgba(10,15,26,0.98) 100%);
            backdrop-filter: blur(20px);
        }
        
        /* 漸層邊框 */
        .gradient-border {
            position: relative;
        }
        .gradient-border::after {
            content: '';
            position: absolute;
            right: 0;
            top: 10%;
            height: 80%;
            width: 1px;
            background: linear-gradient(180deg, transparent 0%, rgba(255,255,255,0.1) 50%, transparent 100%);
        }
        
        /* 動畫 */
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        @keyframes pulse-glow { 0%, 100% { box-shadow: 0 0 20px rgba(16,185,129,0.3); } 50% { box-shadow: 0 0 30px rgba(16,185,129,0.5); } }
        .animate-fade-in { animation: fadeIn 0.4s ease-out; }
        .animate-pulse-glow { animation: pulse-glow 2s ease-in-out infinite; }
        
        /* 主內容區背景 */
        .main-content {
            background: 
                radial-gradient(ellipse at top right, rgba(16,185,129,0.03) 0%, transparent 50%),
                radial-gradient(ellipse at bottom left, rgba(59,130,246,0.03) 0%, transparent 50%),
                #0a0f1a;
        }
    </style>
</head>
<body class="antialiased text-slate-200 selection:bg-accent selection:text-white">

<?php
$current_page = basename($_SERVER['PHP_SELF']);
$current_tab = $_GET['tab'] ?? '';
$current_url = $current_page . ($current_tab ? '?tab=' . $current_tab : '');

// 分類選單結構
$menu_categories = [
    '營運管理' => [
        ['url' => '/admin/verify_payment.php', 'icon' => 'fa-file-invoice-dollar', 'label' => '訂單審核', 'color' => 'emerald'],
    ],
    '紀錄查詢' => [
        ['url' => '/admin/order_history.php', 'icon' => 'fa-receipt', 'label' => '訂單紀錄', 'color' => 'blue'],
        ['url' => '/admin/class_records.php', 'icon' => 'fa-chalkboard-teacher', 'label' => '課程紀錄', 'color' => 'indigo'],
    ],
    '財務報表' => [
        ['url' => '/admin/revenue.php', 'icon' => 'fa-chart-bar', 'label' => '營收報表', 'color' => 'purple'],
        ['url' => '/admin/finance.php', 'icon' => 'fa-chart-pie', 'label' => '財務戰情', 'color' => 'pink'],
    ],
    '人員管理' => [
        ['url' => '/admin/settings.php?tab=students', 'icon' => 'fa-users', 'label' => '學員管理', 'color' => 'blue'],
        ['url' => '/admin/settings.php?tab=coaches', 'icon' => 'fa-chalkboard-teacher', 'label' => '教練管理', 'color' => 'teal', 'badge_key' => 'pending_coaches'],
    ],
    '營運設定' => [
        ['url' => '/admin/settings.php?tab=bank', 'icon' => 'fa-university', 'label' => '基本設定', 'color' => 'slate'],
        ['url' => '/admin/settings.php?tab=packages', 'icon' => 'fa-box-open', 'label' => '課程方案', 'color' => 'emerald'],
        ['url' => '/admin/settings.php?tab=venues', 'icon' => 'fa-map-marker-alt', 'label' => '場地管理', 'color' => 'blue'],
        ['url' => '/admin/settings.php?tab=smtp', 'icon' => 'fa-envelope', 'label' => '郵件設定', 'color' => 'purple'],
    ],
    '首頁設定' => [
        ['url' => '/admin/settings.php?tab=hp_hero', 'icon' => 'fa-image', 'label' => '主視覺與數據', 'color' => 'emerald'],
        ['url' => '/admin/settings.php?tab=blocks', 'icon' => 'fa-th-large', 'label' => '服務卡片', 'color' => 'teal'],
        ['url' => '/admin/settings.php?tab=hp_enroll', 'icon' => 'fa-route', 'label' => '招生資訊', 'color' => 'indigo'],
        ['url' => '/admin/settings.php?tab=hp_info', 'icon' => 'fa-address-card', 'label' => '聯絡與標題', 'color' => 'blue'],
    ],
    '網站內容' => [
        ['url' => '/admin/announcements.php', 'icon' => 'fa-bullhorn', 'label' => '公告管理', 'color' => 'amber'],
        ['url' => '/admin/settings.php?tab=faq', 'icon' => 'fa-question-circle', 'label' => '常見問題', 'color' => 'amber'],
        ['url' => '/admin/settings.php?tab=referral', 'icon' => 'fa-hand-holding-heart', 'label' => '註冊來源', 'color' => 'pink'],
    ],
];

$colors = [
    'emerald' => 'from-emerald-500 to-teal-600',
    'amber' => 'from-amber-500 to-orange-600',
    'blue' => 'from-blue-500 to-cyan-600',
    'indigo' => 'from-indigo-500 to-purple-600',
    'purple' => 'from-purple-500 to-violet-600',
    'pink' => 'from-pink-500 to-rose-600',
    'teal' => 'from-teal-500 to-cyan-600',
    'slate' => 'from-slate-500 to-slate-600',
];
?>

<div x-data="{ sidebarOpen: window.innerWidth >= 1024, sidebarCollapsed: false }" 
     @resize.window="sidebarOpen = window.innerWidth >= 1024"
     class="flex min-h-screen bg-primary">
    
    <!-- 側邊欄遮罩 (手機版) -->
    <div x-show="sidebarOpen && window.innerWidth < 1024" 
         x-transition:enter="transition-opacity ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition-opacity ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @click="sidebarOpen = false"
         class="fixed inset-0 bg-black/70 backdrop-blur-sm z-40 lg:hidden"></div>

    <!-- 側邊欄 -->
    <aside x-show="sidebarOpen"
           x-transition:enter="transition ease-out duration-300"
           x-transition:enter-start="-translate-x-full"
           x-transition:enter-end="translate-x-0"
           x-transition:leave="transition ease-in duration-200"
           x-transition:leave-start="translate-x-0"
           x-transition:leave-end="-translate-x-full"
           :class="sidebarCollapsed ? 'w-[72px]' : 'w-[280px]'"
           class="fixed lg:sticky top-0 left-0 h-screen glass-sidebar gradient-border z-50 flex flex-col transition-all duration-300 overflow-hidden">
        
        <!-- Logo 區域 -->
        <div class="p-5" :class="sidebarCollapsed ? 'px-3' : ''">
            <a href="/" class="flex items-center gap-3 group" :class="sidebarCollapsed ? 'justify-center' : ''">
                <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-accent via-emerald-500 to-teal-600 flex items-center justify-center shadow-lg shadow-accent/40 flex-shrink-0 group-hover:shadow-accent/60 transition-all duration-300 animate-pulse-glow">
                    <i class="fas fa-baseball-ball text-white text-lg"></i>
                </div>
                <div x-show="!sidebarCollapsed" x-transition.opacity class="overflow-hidden">
                    <div class="text-white font-bold text-lg tracking-tight">風行網球</div>
                    <div class="text-[10px] text-emerald-400/70 uppercase tracking-[0.2em] font-medium">Admin Panel</div>
                </div>
            </a>
        </div>

        <!-- 導航選單 -->
        <nav class="flex-1 px-3 py-2 overflow-y-auto" :class="sidebarCollapsed ? 'px-2' : ''">
            <?php foreach ($menu_categories as $category_name => $items): ?>
            <div x-show="!sidebarCollapsed" class="text-[10px] text-slate-500 uppercase tracking-[0.15em] font-semibold px-4 mb-3 mt-4 first:mt-2"><?php echo $category_name; ?></div>
            <div x-show="sidebarCollapsed" class="h-px bg-slate-700/50 my-2 mx-2"></div>
            
            <?php foreach ($items as $item): 
                $item_path = ltrim($item['url'], '/');
                $is_active = ('admin/' . $current_url) === $item_path || (strpos($item['url'], '?') === false && basename($item['url']) === $current_page);
                $gradient = $colors[$item['color']] ?? 'from-slate-500 to-slate-600';
            ?>
            <a href="<?php echo $item['url']; ?>" 
               class="sidebar-link <?php echo $is_active ? 'active' : ''; ?> group"
               :class="sidebarCollapsed ? 'justify-center px-3' : ''"
               title="<?php echo $item['label']; ?>">
                <div class="w-9 h-9 rounded-xl flex items-center justify-center flex-shrink-0 transition-all duration-300 <?php echo $is_active ? 'bg-gradient-to-br ' . $gradient . ' shadow-lg' : 'bg-slate-800/50 group-hover:bg-slate-700/50'; ?>">
                    <i class="fas <?php echo $item['icon']; ?> text-sm <?php echo $is_active ? 'text-white' : 'text-slate-400 group-hover:text-slate-200'; ?>"></i>
                </div>
                <span x-show="!sidebarCollapsed" x-transition.opacity class="flex-1 truncate"><?php echo $item['label']; ?></span>
                <?php if ($is_active): ?>
                <span x-show="!sidebarCollapsed" class="w-2 h-2 rounded-full bg-accent animate-pulse"></span>
                <?php endif; ?>
            </a>
            <?php endforeach; ?>
            <?php endforeach; ?>

        </nav>

        <!-- 底部用戶資訊 -->
        <div class="p-3 mt-auto">
            <div class="flex items-center gap-3 p-3 rounded-2xl bg-gradient-to-br from-slate-800/80 to-slate-900/80 border border-white/5" :class="sidebarCollapsed ? 'justify-center p-2' : ''">
                <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-violet-500 to-purple-600 flex items-center justify-center text-white font-bold flex-shrink-0 shadow-lg shadow-purple-500/30">
                    <?php echo mb_substr($_SESSION['name'] ?? 'A', 0, 1); ?>
                </div>
                <div x-show="!sidebarCollapsed" x-transition.opacity class="flex-1 min-w-0">
                    <div class="text-white font-semibold text-sm truncate"><?php echo htmlspecialchars($_SESSION['name'] ?? '管理員'); ?></div>
                    <div class="text-[11px] text-emerald-400/80 font-medium">系統管理員</div>
                </div>
                <a x-show="!sidebarCollapsed" href="/logout.php" class="w-8 h-8 rounded-lg bg-red-500/10 hover:bg-red-500/20 flex items-center justify-center text-red-400 hover:text-red-300 transition-all" title="登出">
                    <i class="fas fa-sign-out-alt text-sm"></i>
                </a>
            </div>
            
            <!-- 收合按鈕 (桌面版) -->
            <button @click="sidebarCollapsed = !sidebarCollapsed" 
                    class="hidden lg:flex w-full mt-2 items-center justify-center gap-2 py-2.5 rounded-xl text-slate-500 hover:text-white hover:bg-white/5 transition-all text-xs border border-transparent hover:border-white/10">
                <i class="fas transition-transform duration-300" :class="sidebarCollapsed ? 'fa-angles-right' : 'fa-angles-left'"></i>
                <span x-show="!sidebarCollapsed" x-transition.opacity>收合選單</span>
            </button>
        </div>
    </aside>

    <!-- 主要內容區 -->
    <div class="flex-1 flex flex-col min-h-screen main-content">
        <!-- 頂部導航列 -->
        <header class="sticky top-0 z-30 bg-primary/60 backdrop-blur-2xl border-b border-white/5">
            <div class="flex items-center justify-between px-4 lg:px-8 py-4">
                <!-- 左側：漢堡選單 + 麵包屑 -->
                <div class="flex items-center gap-4">
                    <button @click="sidebarOpen = !sidebarOpen" class="lg:hidden w-11 h-11 rounded-xl bg-white/5 hover:bg-white/10 border border-white/10 flex items-center justify-center text-slate-400 hover:text-white transition-all">
                        <i class="fas fa-bars"></i>
                    </button>
                    
                    <div class="hidden sm:flex items-center gap-3 text-sm">
                        <a href="/admin/settings.php" class="w-8 h-8 rounded-lg bg-white/5 flex items-center justify-center text-slate-500 hover:text-white hover:bg-white/10 transition-all">
                            <i class="fas fa-home text-xs"></i>
                        </a>
                        <i class="fas fa-chevron-right text-[10px] text-slate-600"></i>
                        <span class="text-white font-semibold"><?php echo $page_title ?? '管理後台'; ?></span>
                    </div>
                </div>

                <!-- 右側：快速操作 -->
                <div class="flex items-center gap-3">
                    <a href="/admin/verify_payment.php" class="relative w-11 h-11 rounded-xl bg-white/5 hover:bg-white/10 border border-white/10 flex items-center justify-center text-slate-400 hover:text-white transition-all group" title="訂單審核">
                        <i class="fas fa-bell group-hover:animate-bounce"></i>
                    </a>
                    <a href="/" target="_blank" class="w-11 h-11 rounded-xl bg-white/5 hover:bg-white/10 border border-white/10 flex items-center justify-center text-slate-400 hover:text-white transition-all" title="查看前台">
                        <i class="fas fa-external-link-alt"></i>
                    </a>
                    <div class="hidden sm:block w-px h-8 bg-white/10 mx-1"></div>
                    <a href="/logout.php" class="hidden sm:flex items-center gap-2 px-5 py-2.5 rounded-xl bg-gradient-to-r from-red-500/20 to-rose-500/20 hover:from-red-500/30 hover:to-rose-500/30 border border-red-500/20 text-red-400 text-sm font-medium transition-all">
                        <i class="fas fa-sign-out-alt"></i>
                        <span>登出</span>
                    </a>
                </div>
            </div>
        </header>

        <!-- 頁面內容 -->
        <main class="flex-1 p-4 lg:p-8 overflow-x-hidden animate-fade-in">
