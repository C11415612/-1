<?php
require_once '../config.php';
requireRole('admin');

$page_title = '營收報表';
$filter_region = isset($_GET['region']) ? $_GET['region'] : '';
$filter_venue = isset($_GET['venue']) ? intval($_GET['venue']) : 0;
$filter_coach = isset($_GET['coach']) ? intval($_GET['coach']) : 0;
$filter_month = isset($_GET['month']) ? $_GET['month'] : date('Y-m');

$regions = $REGIONS;

$venues = $pdo->query("SELECT id, name, region FROM venues WHERE is_active = 1 ORDER BY region, name")->fetchAll();
$coaches = $pdo->query("SELECT u.id, u.name, u.nickname FROM users u WHERE u.role = 'coach' AND u.is_active = 1")->fetchAll();

$sql = "
    SELECT 
        t.*,
        b.id as booking_id,
        s.start_time,
        s.duration_hours,
        s.coach_id,
        u.name as coach_name,
        u.nickname as coach_nickname,
        v.name as venue_name,
        v.region
    FROM transactions t
    JOIN bookings b ON t.booking_id = b.id
    JOIN schedules s ON b.schedule_id = s.id
    JOIN users u ON s.coach_id = u.id
    JOIN venues v ON s.venue_id = v.id
    WHERE DATE_FORMAT(s.start_time, '%Y-%m') = ?
";
$params = [$filter_month];

if ($filter_region) {
    $sql .= " AND v.region = ?";
    $params[] = $filter_region;
}
if ($filter_venue) {
    $sql .= " AND s.venue_id = ?";
    $params[] = $filter_venue;
}
if ($filter_coach) {
    $sql .= " AND s.coach_id = ?";
    $params[] = $filter_coach;
}

$sql .= " ORDER BY s.start_time DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$transactions = $stmt->fetchAll();

$total_revenue = 0;
$total_venue_cost = 0;
$total_light_cost = 0;
$total_coach_fee = 0;
$total_profit = 0;
$coach_stats = [];
$region_stats = ['north' => 0, 'central' => 0, 'south' => 0, 'east' => 0];

foreach ($transactions as $t) {
    $total_revenue += $t['total_revenue'];
    $total_venue_cost += $t['venue_cost'];
    $total_light_cost += $t['light_cost'] ?? 0;
    $total_coach_fee += $t['coach_fee'];
    $total_profit += $t['company_profit'];
    
    $coach_id = $t['coach_id'];
    if (!isset($coach_stats[$coach_id])) {
        $coach_stats[$coach_id] = [
            'name' => $t['coach_nickname'] ?: $t['coach_name'],
            'hours' => 0,
            'revenue' => 0,
            'fee' => 0
        ];
    }
    $coach_stats[$coach_id]['hours'] += $t['duration_hours'] ?? 1;
    $coach_stats[$coach_id]['revenue'] += $t['total_revenue'];
    $coach_stats[$coach_id]['fee'] += $t['coach_fee'];
    
    if (isset($region_stats[$t['region']])) {
        $region_stats[$t['region']] += $t['total_revenue'];
    }
}

$max_region_revenue = max($region_stats) ?: 1;

require_once '../includes/admin_header.php';
?>

<div class="max-w-7xl mx-auto">
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-8">
        <div>
            <h1 class="text-3xl font-bold text-white">營收管理</h1>
            <p class="text-slate-400 mt-1">查看各區域、場地、教練的營收統計</p>
        </div>
    </div>

    <form method="GET" class="glass-card mb-8 p-6">
        <div class="grid md:grid-cols-5 gap-4 items-end">
            <div>
                <label class="block text-sm text-slate-400 mb-2">月份</label>
                <input type="month" name="month" value="<?php echo $filter_month; ?>" class="w-full">
            </div>
            <div x-data="{ selectedRegion: '<?php echo $filter_region; ?>' }">
                <label class="block text-sm text-slate-400 mb-2">區域</label>
                <select name="region" x-model="selectedRegion" class="w-full">
                    <option value="">全部區域</option>
                    <?php foreach ($regions as $key => $name): ?>
                        <option value="<?php echo $key; ?>" <?php echo $filter_region == $key ? 'selected' : ''; ?>><?php echo $name; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-sm text-slate-400 mb-2">場地</label>
                <select name="venue" class="w-full">
                    <option value="0">全部場地</option>
                    <?php foreach ($venues as $v): ?>
                        <option value="<?php echo $v['id']; ?>" <?php echo $filter_venue == $v['id'] ? 'selected' : ''; ?>>
                            [<?php echo $regions[$v['region']] ?? ''; ?>] <?php echo htmlspecialchars($v['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-sm text-slate-400 mb-2">教練</label>
                <select name="coach" class="w-full">
                    <option value="0">全部教練</option>
                    <?php foreach ($coaches as $c): ?>
                        <option value="<?php echo $c['id']; ?>" <?php echo $filter_coach == $c['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($c['nickname'] ?: $c['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="btn btn-primary flex-1">
                    <i class="fas fa-search mr-2"></i> 查詢
                </button>
                <a href="export.php?type=revenue&month=<?php echo $filter_month; ?><?php echo $filter_region ? '&region='.$filter_region : ''; ?><?php echo $filter_venue ? '&venue='.$filter_venue : ''; ?><?php echo $filter_coach ? '&coach='.$filter_coach : ''; ?>" 
                   class="btn bg-green-500/10 hover:bg-green-500/20 border border-green-500/20 text-green-400 flex-1">
                    <i class="fas fa-file-excel mr-2"></i> 匯出
                </a>
            </div>
        </div>
    </form>

    <div class="grid md:grid-cols-5 gap-4 mb-8">
        <div class="glass-card text-center">
            <div class="text-slate-400 text-sm mb-2">總營收</div>
            <div class="text-3xl font-bold text-white">NT$ <?php echo number_format($total_revenue); ?></div>
        </div>
        <div class="glass-card text-center">
            <div class="text-slate-400 text-sm mb-2">場地費</div>
            <div class="text-2xl font-bold text-orange-400">NT$ <?php echo number_format($total_venue_cost); ?></div>
        </div>
        <div class="glass-card text-center">
            <div class="text-slate-400 text-sm mb-2">燈光費</div>
            <div class="text-2xl font-bold text-yellow-400">NT$ <?php echo number_format($total_light_cost); ?></div>
        </div>
        <div class="glass-card text-center">
            <div class="text-slate-400 text-sm mb-2">教練費</div>
            <div class="text-2xl font-bold text-blue-400">NT$ <?php echo number_format($total_coach_fee); ?></div>
        </div>
        <div class="glass-card text-center">
            <div class="text-slate-400 text-sm mb-2">公司利潤</div>
            <div class="text-3xl font-bold text-accent">NT$ <?php echo number_format($total_profit); ?></div>
        </div>
    </div>

    <div class="grid md:grid-cols-2 gap-8 mb-8">
        <div class="glass-card">
            <h3 class="text-lg font-bold text-white mb-6">區域營收分布</h3>
            <div class="space-y-4">
                <?php foreach ($regions as $key => $name): ?>
                    <div>
                        <div class="flex justify-between text-sm mb-1">
                            <span class="text-slate-300"><?php echo $name; ?></span>
                            <span class="text-white font-bold">NT$ <?php echo number_format($region_stats[$key]); ?></span>
                        </div>
                        <div class="h-6 bg-slate-800 rounded-full overflow-hidden">
                            <div class="h-full bg-gradient-to-r from-accent to-green-400 rounded-full transition-all duration-500" 
                                 style="width: <?php echo ($region_stats[$key] / $max_region_revenue) * 100; ?>%"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="glass-card">
            <h3 class="text-lg font-bold text-white mb-6">教練統計</h3>
            <?php if (empty($coach_stats)): ?>
                <p class="text-slate-500 text-center py-8">本月無資料</p>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="text-xs text-slate-500 uppercase border-b border-white/10">
                            <tr>
                                <th class="text-left py-2">教練</th>
                                <th class="text-right py-2">時數</th>
                                <th class="text-right py-2">營收</th>
                                <th class="text-right py-2">教練費</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/5">
                            <?php foreach ($coach_stats as $cs): ?>
                                <tr class="hover:bg-white/5">
                                    <td class="py-3 text-white font-medium"><?php echo htmlspecialchars($cs['name']); ?></td>
                                    <td class="py-3 text-right text-slate-300"><?php echo $cs['hours']; ?> 小時</td>
                                    <td class="py-3 text-right text-white">NT$ <?php echo number_format($cs['revenue']); ?></td>
                                    <td class="py-3 text-right text-accent">NT$ <?php echo number_format($cs['fee']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

</div>

<?php require_once '../includes/admin_footer.php'; ?>
