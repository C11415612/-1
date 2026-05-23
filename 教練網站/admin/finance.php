<?php
require_once '../config.php';
requireRole('admin');

$page_title = '財務戰情室';

// 數據查詢 (不變)
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-d');

$stats = $pdo->prepare("SELECT COUNT(id) as total, COALESCE(SUM(total_revenue),0) as rev, COALESCE(SUM(company_profit),0) as profit, COALESCE(SUM(coach_fee),0) as coach_fee, COALESCE(SUM(venue_cost),0) as venue_cost FROM transactions WHERE DATE(created_at) BETWEEN ? AND ?");
$stats->execute([$start_date, $end_date]);
$s = $stats->fetch();

$chart_data = $pdo->prepare("SELECT DATE(created_at) as d, SUM(total_revenue) as r, SUM(company_profit) as p FROM transactions WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY d ORDER BY d");
$chart_data->execute([$start_date, $end_date]);
$charts = $chart_data->fetchAll();

$transactions = $pdo->prepare("SELECT t.*, u.name as s_name, c.name as c_name FROM transactions t JOIN bookings b ON t.booking_id=b.id JOIN users u ON b.student_id=u.id JOIN schedules s ON b.schedule_id=s.id JOIN users c ON s.coach_id=c.id WHERE DATE(t.created_at) BETWEEN ? AND ? ORDER BY t.created_at DESC");
$transactions->execute([$start_date, $end_date]);
$list = $transactions->fetchAll();

$dates = array_column($charts, 'd');
$revs = array_column($charts, 'r');
$profs = array_column($charts, 'p');

require_once '../includes/admin_header.php';
?>

<div class="max-w-7xl mx-auto">
    <!-- Header -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-end mb-8 gap-6">
        <div>
            <h1 class="text-3xl font-bold text-white">財務戰情室</h1>
            <p class="text-slate-400">營收趨勢與成本分析</p>
        </div>
        
        <div class="w-full md:w-auto flex gap-2">
            <form method="GET" class="flex gap-2 bg-slate-800/50 p-2 rounded-xl border border-white/10">
                <input type="date" name="start_date" value="<?php echo $start_date; ?>" class="flex-1 bg-transparent border-none text-white text-sm focus:ring-0 min-w-0">
                <span class="text-slate-500 self-center">to</span>
                <input type="date" name="end_date" value="<?php echo $end_date; ?>" class="flex-1 bg-transparent border-none text-white text-sm focus:ring-0 min-w-0">
                <button type="submit" class="bg-accent hover:bg-orange-600 text-white px-4 py-2 rounded-lg text-sm font-bold">Go</button>
            </form>
            <a href="export.php?type=finance&month=<?php echo date('Y-m', strtotime($start_date)); ?>" 
               class="bg-green-500/10 hover:bg-green-500/20 border border-green-500/20 text-green-400 px-4 py-2 rounded-lg text-sm font-bold flex items-center gap-2">
                <i class="fas fa-file-excel"></i> 匯出
            </a>
        </div>
    </div>

    <!-- KPI Cards (Grid) -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
        <div class="glass-card relative overflow-hidden p-6">
            <div class="text-slate-400 text-xs font-bold uppercase tracking-wider mb-2">總營收 Revenue</div>
            <div class="text-4xl font-black text-white">$<?php echo number_format($s['rev']); ?></div>
            <div class="mt-4 h-1.5 w-full bg-slate-700/50 rounded-full overflow-hidden">
                <div class="h-full bg-blue-500 w-[70%] rounded-full shadow-[0_0_10px_rgba(59,130,246,0.5)]"></div>
            </div>
        </div>
        
        <div class="glass-card relative overflow-hidden p-6 border-green-500/20">
            <div class="text-green-400 text-xs font-bold uppercase tracking-wider mb-2">淨利 Profit</div>
            <div class="text-4xl font-black text-white">$<?php echo number_format($s['profit']); ?></div>
            <div class="mt-4 h-1.5 w-full bg-slate-700/50 rounded-full overflow-hidden">
                <div class="h-full bg-green-500 w-[45%] rounded-full shadow-[0_0_10px_rgba(34,197,94,0.5)]"></div>
            </div>
        </div>

        <div class="glass-card relative overflow-hidden p-6">
            <div class="text-slate-400 text-xs font-bold uppercase tracking-wider mb-2">完課數 Classes</div>
            <div class="text-4xl font-black text-white"><?php echo number_format($s['total']); ?></div>
            <div class="text-xs text-slate-500 mt-4">平均客單價 $<?php echo $s['total'] > 0 ? number_format($s['rev']/$s['total']) : 0; ?></div>
        </div>
    </div>

    <!-- Charts -->
    <div class="grid lg:grid-cols-3 gap-8 mb-8">
        <div class="lg:col-span-2 glass-card p-6">
            <h3 class="text-lg font-bold text-white mb-6">營收趨勢</h3>
            <div class="relative h-64 w-full">
                <canvas id="trendChart"></canvas>
            </div>
        </div>
        <div class="glass-card p-6">
            <h3 class="text-lg font-bold text-white mb-6">成本結構</h3>
            <div class="relative h-64 w-full flex justify-center">
                <canvas id="pieChart"></canvas>
            </div>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
Chart.defaults.color = '#94a3b8';
Chart.defaults.borderColor = 'rgba(255,255,255,0.05)';
// (Chart configs remain same, just rendering context optimized)
new Chart(document.getElementById('trendChart'), {
    type: 'line',
    data: {
        labels: <?php echo json_encode($dates); ?>,
        datasets: [{
            label: '營收', data: <?php echo json_encode($revs); ?>,
            borderColor: '#3b82f6', backgroundColor: 'rgba(59, 130, 246, 0.1)', fill: true, tension: 0.4
        }, {
            label: '淨利', data: <?php echo json_encode($profs); ?>,
            borderColor: '#22c55e', borderDash: [5, 5], tension: 0.4
        }]
    },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'top', align: 'end' } }, scales: { y: { beginAtZero: true } } }
});
new Chart(document.getElementById('pieChart'), {
    type: 'doughnut',
    data: {
        labels: ['場地', '教練', '淨利'],
        datasets: [{
            data: [<?php echo $s['venue_cost']; ?>, <?php echo $s['coach_fee']; ?>, <?php echo $s['profit']; ?>],
            backgroundColor: ['#ef4444', '#f59e0b', '#22c55e'], borderWidth: 0
        }]
    },
    options: { responsive: true, maintainAspectRatio: false, cutout: '70%', plugins: { legend: { position: 'bottom' } } }
});
</script>

<?php require_once '../includes/admin_footer.php'; ?>
