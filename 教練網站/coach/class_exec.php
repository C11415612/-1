<?php
require_once '../config.php';
requireRole('coach');
require_once '../includes/header.php';

$message = '';
$error = '';

$DEFAULT_CLASS_VALUE = floatval(getSetting('default_class_price', 1500));

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['booking_id'])) {
    $booking_id = intval($_POST['booking_id']);
    
    try {
        $pdo->beginTransaction();
        
        $stmt = $pdo->prepare("
            SELECT b.*, s.venue_id, s.start_time, s.duration_hours, s.price_per_session, cp.base_hourly_rate
            FROM bookings b
            JOIN schedules s ON b.schedule_id = s.id
            LEFT JOIN coach_profiles cp ON s.coach_id = cp.user_id
            WHERE b.id = ? AND s.coach_id = ? AND b.status IN ('confirmed', 'reserved', 'in_progress')
        ");
        $stmt->execute([$booking_id, $_SESSION['user_id']]);
        $booking = $stmt->fetch();
        
        if ($booking) {
            $signature_path = null;
            if (!empty($_POST['signature_data'])) {
                $data = $_POST['signature_data'];
                if (preg_match('/^data:image\/(\w+);base64,/', $data, $type)) {
                    $data = substr($data, strpos($data, ',') + 1);
                    $data = base64_decode($data);
                    $signature_path = 'sig_' . time() . '_' . $booking_id . '.png';
                    file_put_contents('../assets/images/' . $signature_path, $data);
                }
            }
            
            $photo_path = handleImageUpload('class_photo', 'class_' . $booking_id);
            
            $pdo->prepare("UPDATE bookings SET status = 'completed', signature_img = ?, class_photo_img = ?, completed_at = NOW(), coach_note = ? WHERE id = ?")
                ->execute([$signature_path, $photo_path, $_POST['coach_note'] ?? '', $booking_id]);
            
            $pdo->prepare("UPDATE schedules SET status = 'completed' WHERE id = ?")->execute([$booking['schedule_id']]);
            
            // 計算收費：教練費用
            $class_price = $booking['price_per_session'] ?? $booking['base_hourly_rate'] ?? $DEFAULT_CLASS_VALUE;
            
            // 計算場地費和燈光費
            $venue_fees = calculateVenueFee($booking['venue_id'], $booking['start_time'], $booking['duration_hours']);
            $venue_cost = $venue_fees['venue_fee'] + ($venue_fees['peak_surcharge'] ?? 0);
            $light_cost = $venue_fees['light_fee'];
            
            // 教練抽成 70%
            $coach_fee = $class_price * 0.7;
            
            // 公司利潤 = 總收入 - 場地費(含尖峰使用費) - 燈光費 - 教練費
            $company_profit = $class_price - $venue_cost - $light_cost - $coach_fee;
            
            $pdo->prepare("INSERT INTO transactions (booking_id, total_revenue, venue_cost, light_cost, coach_fee, company_profit) VALUES (?, ?, ?, ?, ?, ?)")
                ->execute([$booking_id, $class_price, $venue_cost, $light_cost, $coach_fee, $company_profit]);
            
            $pdo->commit();
            $message = "課程已完成核銷！";
        } else {
            $error = "找不到該預約或已完成";
        }
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = "核銷失敗: " . $e->getMessage();
    }
}

$filter_status = isset($_GET['status']) ? $_GET['status'] : 'pending';

$pending_bookings = $pdo->prepare("
    SELECT b.*, s.start_time, s.end_time, s.duration_hours,
           u.name as student_name, u.nickname as student_nickname, u.avatar as student_avatar, u.phone as student_phone, 
           u.email as student_email, u.tennis_level_custom, u.health_status, u.learning_goals,
           v.name as venue_name, v.region, v.address,
           COALESCE(s.price_per_session, cp.base_hourly_rate, ?) as display_price
    FROM bookings b
    JOIN schedules s ON b.schedule_id = s.id
    JOIN users u ON b.student_id = u.id
    JOIN venues v ON s.venue_id = v.id
    LEFT JOIN coach_profiles cp ON s.coach_id = cp.user_id
    WHERE s.coach_id = ? AND b.status IN ('reserved', 'confirmed', 'in_progress')
    ORDER BY s.start_time ASC
");
$pending_bookings->execute([$DEFAULT_CLASS_VALUE, $_SESSION['user_id']]);
$pending_list = $pending_bookings->fetchAll();

$completed_bookings = $pdo->prepare("
    SELECT b.*, s.start_time, s.end_time, 
           u.name as student_name, u.nickname as student_nickname, u.avatar as student_avatar,
           v.name as venue_name,
           t.total_revenue, t.coach_fee
    FROM bookings b
    JOIN schedules s ON b.schedule_id = s.id
    JOIN users u ON b.student_id = u.id
    JOIN venues v ON s.venue_id = v.id
    LEFT JOIN transactions t ON b.id = t.booking_id
    WHERE s.coach_id = ? AND b.status = 'completed'
    ORDER BY b.completed_at DESC
    LIMIT 20
");
$completed_bookings->execute([$_SESSION['user_id']]);
$completed_list = $completed_bookings->fetchAll();

$regions = $REGIONS;
?>

<div class="container py-12" x-data="{ showModal: false, currentBooking: null, studentName: '', activeTab: 'pending', showStudentModal: false, currentStudent: null }">
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-8">
        <div class="flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-blue-500/20 flex items-center justify-center text-blue-400">
                <i class="fas fa-clipboard-check text-2xl"></i>
            </div>
            <div>
                <h1 class="text-3xl font-bold text-white">課程執行</h1>
                <p class="text-slate-400">進行簽到、拍照與核銷作業</p>
            </div>
        </div>
        
        <div class="flex p-1 bg-slate-800/50 rounded-xl border border-white/5">
            <button @click="activeTab = 'pending'" :class="activeTab === 'pending' ? 'bg-accent text-white' : 'text-slate-400 hover:text-white'" class="px-4 py-2 rounded-lg text-sm font-bold transition-all">
                待執行 <span class="ml-1 px-1.5 py-0.5 rounded bg-white/20 text-xs"><?php echo count($pending_list); ?></span>
            </button>
            <button @click="activeTab = 'completed'" :class="activeTab === 'completed' ? 'bg-green-500 text-white' : 'text-slate-400 hover:text-white'" class="px-4 py-2 rounded-lg text-sm font-bold transition-all">
                已完成 <span class="ml-1 px-1.5 py-0.5 rounded bg-white/20 text-xs"><?php echo count($completed_list); ?></span>
            </button>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="mb-6 p-4 rounded-xl bg-green-500/10 border border-green-500/20 text-green-400 flex items-center gap-3">
            <i class="fas fa-check-circle text-xl"></i> <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="mb-6 p-4 rounded-xl bg-red-500/10 border border-red-500/20 text-red-400 flex items-center gap-3">
            <i class="fas fa-exclamation-circle text-xl"></i> <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>

    <div x-show="activeTab === 'pending'" class="grid md:grid-cols-2 lg:grid-cols-3 gap-6">
        <?php foreach ($pending_list as $b): ?>
        <div class="glass-card p-0 overflow-hidden flex flex-col">
            <div class="p-6 flex-grow">
                <div class="flex justify-between items-start mb-4 cursor-pointer hover:bg-slate-700/30 -m-2 p-2 rounded-lg transition-colors"
                     @click="showStudentModal = true; currentStudent = {
                         name: '<?php echo htmlspecialchars($b['student_nickname'] ?: $b['student_name'], ENT_QUOTES); ?>',
                         avatar: '<?php echo htmlspecialchars($b['student_avatar'] ?? '', ENT_QUOTES); ?>',
                         phone: '<?php echo htmlspecialchars($b['student_phone'] ?? '', ENT_QUOTES); ?>',
                         email: '<?php echo htmlspecialchars($b['student_email'] ?? '', ENT_QUOTES); ?>',
                         level: '<?php echo htmlspecialchars($b['tennis_level_custom'] ?? '未設定', ENT_QUOTES); ?>',
                         health: '<?php echo htmlspecialchars($b['health_status'] ?? '', ENT_QUOTES); ?>',
                         goals: '<?php echo htmlspecialchars($b['learning_goals'] ?? '', ENT_QUOTES); ?>'
                     }">
                    <div>
                        <span class="text-xs text-slate-400 uppercase tracking-wider font-bold">學員</span>
                        <h3 class="text-xl font-bold text-white mt-1"><?php echo htmlspecialchars($b['student_nickname'] ?: $b['student_name']); ?></h3>
                        <?php if ($b['student_nickname'] && $b['student_name'] && $b['student_nickname'] !== $b['student_name']): ?>
                            <p class="text-slate-500 text-xs mt-0.5"><?php echo htmlspecialchars($b['student_name']); ?></p>
                        <?php endif; ?>
                        <span class="text-xs px-2 py-0.5 rounded bg-accent/20 text-accent"><?php echo htmlspecialchars($b['tennis_level_custom'] ?? '未設定'); ?></span>
                    </div>
                    <?php if ($b['student_avatar']): ?>
                        <img src="/assets/images/<?php echo htmlspecialchars($b['student_avatar']); ?>" class="w-12 h-12 rounded-full object-cover border-2 border-slate-700">
                    <?php else: ?>
                        <div class="w-12 h-12 rounded-full bg-slate-700 flex items-center justify-center text-slate-400">
                            <i class="fas fa-user"></i>
                        </div>
                    <?php endif; ?>
                </div>
                
                <div class="space-y-3 mb-4">
                    <div class="flex items-center gap-3 text-slate-300">
                        <i class="fas fa-clock text-accent w-5 text-center"></i>
                        <div>
                            <div class="font-bold"><?php echo date('H:i', strtotime($b['start_time'])); ?></div>
                            <div class="text-xs text-slate-500"><?php echo date('Y/m/d', strtotime($b['start_time'])); ?> (<?php echo ['日','一','二','三','四','五','六'][date('w', strtotime($b['start_time']))]; ?>)</div>
                        </div>
                    </div>
                    <div class="flex items-center gap-3 text-slate-300">
                        <i class="fas fa-map-marker-alt text-accent w-5 text-center"></i>
                        <div>
                            <div><?php echo htmlspecialchars($b['venue_name']); ?></div>
                            <div class="text-xs text-slate-500"><?php echo $regions[$b['region']] ?? ''; ?></div>
                        </div>
                    </div>
                    <div class="flex items-center gap-3 text-accent">
                        <i class="fas fa-dollar-sign w-5 text-center"></i>
                        <span class="font-bold">NT$ <?php echo number_format($b['display_price']); ?></span>
                    </div>
                </div>
            </div>
            
            <div class="p-4 bg-slate-800/50 border-t border-white/5">
                <button @click="showModal = true; currentBooking = <?php echo $b['id']; ?>; studentName = '<?php echo htmlspecialchars($b['student_name'], ENT_QUOTES); ?>'; $nextTick(() => { resetForm(); resizeCanvas(); })" 
                        class="btn btn-primary w-full py-3 shadow-lg shadow-accent/20">
                    開始核銷 <i class="fas fa-play ml-2"></i>
                </button>
            </div>
        </div>
        <?php endforeach; ?>
        
        <?php if(count($pending_list)==0): ?>
            <div class="col-span-full py-20 text-center text-slate-500 glass-card">
                <i class="fas fa-glass-cheers text-5xl mb-4 opacity-50"></i>
                <p class="text-lg">目前沒有待執行的課程，休息一下吧！</p>
            </div>
        <?php endif; ?>
    </div>

    <div x-show="activeTab === 'completed'" class="space-y-4">
        <?php foreach ($completed_list as $b): ?>
        <div class="glass-card p-4 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div class="flex items-center gap-4">
                <?php if ($b['student_avatar']): ?>
                    <img src="/assets/images/<?php echo htmlspecialchars($b['student_avatar']); ?>" class="w-12 h-12 rounded-full object-cover">
                <?php else: ?>
                    <div class="w-12 h-12 rounded-full bg-slate-700 flex items-center justify-center text-slate-400">
                        <i class="fas fa-user"></i>
                    </div>
                <?php endif; ?>
                <div>
                    <h3 class="font-bold text-white"><?php echo htmlspecialchars($b['student_nickname'] ?: $b['student_name']); ?></h3>
                    <?php if ($b['student_nickname'] && $b['student_name'] && $b['student_nickname'] !== $b['student_name']): ?>
                        <div class="text-slate-500 text-xs"><?php echo htmlspecialchars($b['student_name']); ?></div>
                    <?php endif; ?>
                    <div class="text-sm text-slate-400">
                        <?php echo date('Y/m/d H:i', strtotime($b['start_time'])); ?> · <?php echo htmlspecialchars($b['venue_name']); ?>
                    </div>
                </div>
            </div>
            <div class="flex items-center gap-4">
                <?php if ($b['signature_img']): ?>
                    <span class="text-green-400 text-xs"><i class="fas fa-signature mr-1"></i>已簽名</span>
                <?php endif; ?>
                <div class="text-right">
                    <div class="text-accent font-bold">NT$ <?php echo number_format($b['total_revenue'] ?? 0); ?></div>
                    <div class="text-xs text-slate-500">教練費: $<?php echo number_format($b['coach_fee'] ?? 0); ?></div>
                </div>
                <span class="px-3 py-1 rounded-full bg-green-500/20 text-green-400 text-xs font-bold">
                    <i class="fas fa-check mr-1"></i>已完成
                </span>
            </div>
        </div>
        <?php endforeach; ?>
        
        <?php if(count($completed_list)==0): ?>
            <div class="py-20 text-center text-slate-500 glass-card">
                <i class="fas fa-history text-5xl mb-4 opacity-50"></i>
                <p class="text-lg">尚無已完成的課程紀錄</p>
            </div>
        <?php endif; ?>
    </div>

    <div x-show="showStudentModal" style="display:none" class="fixed inset-0 z-50 flex items-center justify-center p-4" @keydown.escape.window="showStudentModal = false">
        <div x-show="showStudentModal" x-transition.opacity class="absolute inset-0 bg-black/80 backdrop-blur-sm" @click="showStudentModal = false"></div>
        <div x-show="showStudentModal" x-transition.scale class="relative w-full max-w-md bg-slate-900 border border-white/10 rounded-2xl shadow-2xl overflow-hidden">
            <div class="p-6 border-b border-white/10 bg-slate-800 flex justify-between items-center">
                <h3 class="text-xl font-bold text-white">學員資料</h3>
                <button @click="showStudentModal = false" class="text-slate-400 hover:text-white"><i class="fas fa-times text-xl"></i></button>
            </div>
            <div class="p-6">
                <div class="flex items-center gap-4 mb-6">
                    <template x-if="currentStudent && currentStudent.avatar">
                        <img :src="'/assets/images/' + currentStudent.avatar" class="w-16 h-16 rounded-full object-cover border-2 border-accent">
                    </template>
                    <template x-if="currentStudent && !currentStudent.avatar">
                        <div class="w-16 h-16 rounded-full bg-slate-700 flex items-center justify-center text-slate-500 border-2 border-accent">
                            <i class="fas fa-user text-2xl"></i>
                        </div>
                    </template>
                    <div>
                        <h4 class="text-xl font-bold text-white" x-text="currentStudent?.name"></h4>
                        <span class="text-xs px-2 py-0.5 rounded bg-accent/20 text-accent" x-text="currentStudent?.level"></span>
                    </div>
                </div>
                <div class="space-y-4">
                    <div class="flex items-center gap-3">
                        <i class="fas fa-phone text-accent w-5"></i>
                        <span class="text-slate-300" x-text="currentStudent?.phone || '未提供'"></span>
                    </div>
                    <div class="flex items-center gap-3">
                        <i class="fas fa-envelope text-accent w-5"></i>
                        <span class="text-slate-300" x-text="currentStudent?.email || '未提供'"></span>
                    </div>
                    <div x-show="currentStudent?.health">
                        <label class="text-xs text-slate-500 uppercase font-bold block mb-1">健康狀況</label>
                        <p class="text-slate-300 text-sm" x-text="currentStudent?.health"></p>
                    </div>
                    <div x-show="currentStudent?.goals">
                        <label class="text-xs text-slate-500 uppercase font-bold block mb-1">學習目標</label>
                        <p class="text-slate-300 text-sm" x-text="currentStudent?.goals"></p>
                    </div>
                </div>
            </div>
            <div class="p-4 border-t border-white/10 bg-slate-800">
                <button @click="showStudentModal = false" class="btn btn-primary w-full">關閉</button>
            </div>
        </div>
    </div>

    <div x-show="showModal" style="display:none" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div x-show="showModal" x-transition.opacity class="absolute inset-0 bg-black/80 backdrop-blur-sm" @click="showModal = false"></div>
        <div x-show="showModal" x-transition.scale class="relative w-full max-w-lg bg-slate-900 border border-white/10 rounded-2xl shadow-2xl overflow-hidden flex flex-col max-h-[90vh]">
            <div class="p-6 border-b border-white/10 flex justify-between items-center bg-slate-800">
                <h3 class="text-xl font-bold text-white">課程核銷</h3>
                <button @click="showModal = false" class="text-slate-400 hover:text-white"><i class="fas fa-times text-xl"></i></button>
            </div>
            
            <div class="p-6 overflow-y-auto">
                <p class="mb-6 text-slate-300">學員：<span class="text-white font-bold text-lg" x-text="studentName"></span></p>
                
                <form method="POST" enctype="multipart/form-data" id="verifyForm">
                    <input type="hidden" name="booking_id" :value="currentBooking">
                    <input type="hidden" name="signature_data" id="signature-data">

                    <div class="form-group">
                        <label>1. 現場照片 (選填)</label>
                        <div class="relative border-2 border-dashed border-slate-600 rounded-xl p-8 text-center hover:border-accent transition-colors cursor-pointer bg-slate-800/50" id="photo-upload-area">
                            <input type="file" name="class_photo" accept="image/*" capture="environment" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer" id="class-photo-input" onchange="previewPhoto(this)">
                            <div id="photo-placeholder">
                                <i class="fas fa-camera text-3xl text-slate-500 mb-2"></i>
                                <p class="text-sm text-slate-400">點擊拍照或上傳</p>
                            </div>
                            <div id="photo-preview" class="hidden">
                                <img id="photo-preview-img" class="max-h-32 mx-auto rounded-lg">
                                <p class="text-sm text-green-400 mt-2"><i class="fas fa-check mr-1"></i>照片已選擇</p>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>2. 學員簽名 (必填)</label>
                        <div class="border border-slate-600 rounded-xl overflow-hidden bg-white h-48 touch-none relative" id="signature-container">
                            <canvas id="signature-pad" style="width:100%;height:100%;display:block;touch-action:none;"></canvas>
                        </div>
                        <div class="flex justify-between items-center mt-2">
                            <button type="button" id="clear-signature" class="text-xs text-red-400 hover:text-red-300 underline">清除重簽</button>
                            <span id="signature-status" class="text-xs text-slate-500">請在上方簽名</span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>3. 教練備註 (選填)</label>
                        <textarea name="coach_note" rows="2" class="w-full bg-slate-800 border-slate-700 rounded-lg" placeholder="課程內容、學員表現等..."></textarea>
                    </div>
                </form>
            </div>
            
            <div class="p-6 border-t border-white/10 bg-slate-800 flex gap-4">
                <button @click="showModal = false" class="btn btn-outline flex-1">取消</button>
                <button onclick="submitForm()" class="btn btn-primary flex-1">
                    <i class="fas fa-check mr-2"></i>確認完課
                </button>
            </div>
        </div>
    </div>
</div>

<script>
let signatureCanvas = null;
let signatureCtx = null;
let isDrawing = false;
let lastX = 0;
let lastY = 0;

function previewPhoto(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            document.getElementById('photo-placeholder').classList.add('hidden');
            document.getElementById('photo-preview').classList.remove('hidden');
            document.getElementById('photo-preview-img').src = e.target.result;
        };
        reader.readAsDataURL(input.files[0]);
    }
}

function initSignaturePad() {
    const canvas = document.getElementById('signature-pad');
    if (!canvas) return;
    
    const container = document.getElementById('signature-container');
    if (!container) return;
    
    const rect = container.getBoundingClientRect();
    if (rect.width === 0 || rect.height === 0) {
        setTimeout(initSignaturePad, 100);
        return;
    }
    
    signatureCanvas = canvas;
    const ratio = Math.max(window.devicePixelRatio || 1, 1);
    
    canvas.width = rect.width * ratio;
    canvas.height = rect.height * ratio;
    canvas.style.width = rect.width + 'px';
    canvas.style.height = rect.height + 'px';
    
    signatureCtx = canvas.getContext('2d');
    signatureCtx.scale(ratio, ratio);
    signatureCtx.strokeStyle = '#000';
    signatureCtx.lineWidth = 3;
    signatureCtx.lineCap = 'round';
    signatureCtx.lineJoin = 'round';
    signatureCtx.fillStyle = '#fff';
    signatureCtx.fillRect(0, 0, rect.width, rect.height);
    
    // Remove old listeners
    canvas.replaceWith(canvas.cloneNode(true));
    signatureCanvas = document.getElementById('signature-pad');
    signatureCtx = signatureCanvas.getContext('2d');
    signatureCtx.scale(ratio, ratio);
    signatureCtx.strokeStyle = '#000';
    signatureCtx.lineWidth = 3;
    signatureCtx.lineCap = 'round';
    signatureCtx.lineJoin = 'round';
    signatureCtx.fillStyle = '#fff';
    signatureCtx.fillRect(0, 0, rect.width, rect.height);
    
    function getPos(event) {
        const rect = signatureCanvas.getBoundingClientRect();
        let clientX, clientY;
        if (event.touches && event.touches.length > 0) {
            clientX = event.touches[0].clientX;
            clientY = event.touches[0].clientY;
        } else {
            clientX = event.clientX;
            clientY = event.clientY;
        }
        return { x: clientX - rect.left, y: clientY - rect.top };
    }
    
    function startDraw(e) {
        e.preventDefault();
        isDrawing = true;
        const pos = getPos(e);
        lastX = pos.x;
        lastY = pos.y;
    }
    
    function moveDraw(e) {
        if (!isDrawing) return;
        e.preventDefault();
        const pos = getPos(e);
        signatureCtx.beginPath();
        signatureCtx.moveTo(lastX, lastY);
        signatureCtx.lineTo(pos.x, pos.y);
        signatureCtx.stroke();
        lastX = pos.x;
        lastY = pos.y;
    }
    
    function endDraw() {
        if (isDrawing) {
            isDrawing = false;
            const hiddenInput = document.getElementById('signature-data');
            if (hiddenInput && signatureCanvas) {
                hiddenInput.value = signatureCanvas.toDataURL('image/png');
                document.getElementById('signature-status').innerHTML = '<i class="fas fa-check text-green-400 mr-1"></i><span class="text-green-400">已簽名</span>';
            }
        }
    }
    
    signatureCanvas.addEventListener('mousedown', startDraw);
    signatureCanvas.addEventListener('touchstart', startDraw, {passive: false});
    signatureCanvas.addEventListener('mousemove', moveDraw);
    signatureCanvas.addEventListener('touchmove', moveDraw, {passive: false});
    signatureCanvas.addEventListener('mouseup', endDraw);
    signatureCanvas.addEventListener('touchend', endDraw);
    signatureCanvas.addEventListener('mouseleave', endDraw);
    
    // Clear button
    const clearBtn = document.getElementById('clear-signature');
    if (clearBtn) {
        clearBtn.onclick = function(e) {
            e.preventDefault();
            const rect = signatureCanvas.getBoundingClientRect();
            signatureCtx.fillStyle = '#fff';
            signatureCtx.fillRect(0, 0, rect.width, rect.height);
            document.getElementById('signature-data').value = '';
            document.getElementById('signature-status').innerHTML = '請在上方簽名';
            document.getElementById('signature-status').className = 'text-xs text-slate-500';
        };
    }
}

function resizeCanvas() {
    setTimeout(initSignaturePad, 150);
}

function submitForm() {
    const signatureData = document.getElementById('signature-data').value;
    if (!signatureData) {
        alert('請先完成學員簽名');
        return;
    }
    document.getElementById('verifyForm').submit();
}

// Reset form when modal opens
function resetForm() {
    document.getElementById('photo-placeholder').classList.remove('hidden');
    document.getElementById('photo-preview').classList.add('hidden');
    document.getElementById('class-photo-input').value = '';
    document.getElementById('signature-data').value = '';
    document.getElementById('signature-status').innerHTML = '請在上方簽名';
    document.getElementById('signature-status').className = 'text-xs text-slate-500';
    const noteField = document.querySelector('textarea[name="coach_note"]');
    if (noteField) noteField.value = '';
}
</script>

<?php require_once '../includes/footer.php'; ?>
