<?php
require_once '../config.php';
requireRole('admin');
require_once '../includes/excel_export.php';

$type = $_GET['type'] ?? '';

// 營收報表匯出
if ($type == 'revenue') {
    $filter_region = $_GET['region'] ?? '';
    $filter_venue = intval($_GET['venue'] ?? 0);
    $filter_coach = intval($_GET['coach'] ?? 0);
    $filter_month = $_GET['month'] ?? date('Y-m');
    
    $sql = "
        SELECT 
            t.*,
            b.id as booking_id,
            s.start_time,
            s.duration_hours,
            u.name as coach_name,
            u.nickname as coach_nickname,
            v.name as venue_name,
            v.region,
            st.name as student_name
        FROM transactions t
        JOIN bookings b ON t.booking_id = b.id
        JOIN schedules s ON b.schedule_id = s.id
        JOIN users u ON s.coach_id = u.id
        JOIN users st ON b.student_id = st.id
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
    $records = $stmt->fetchAll();
    
    $fieldMap = [
        'booking_id' => '預約編號',
        'student_name' => '學員',
        'coach_name' => '教練',
        'venue_name' => '場地',
        'region' => '地區',
        'start_time' => '上課時間',
        'duration_hours' => '時數',
        'total_revenue' => '總收入',
        'venue_cost' => '場地費',
        'light_cost' => '燈光費',
        'coach_fee' => '教練費',
        'company_profit' => '公司利潤',
    ];
    
    $transformer = function($field, $value, $record) {
        if (in_array($field, ['total_revenue', 'venue_cost', 'light_cost', 'coach_fee', 'company_profit'])) {
            return formatMoney($value);
        }
        if ($field == 'start_time') {
            return $value ? date('Y-m-d H:i', strtotime($value)) : '';
        }
        if ($field == 'region') {
            $regions = ['north' => '北部', 'central' => '中部', 'south' => '南部', 'east' => '東部'];
            return $regions[$value] ?? $value;
        }
        return $value;
    };
    
    $exportData = prepareExportData($records, $fieldMap, $transformer);
    exportToExcel($exportData['data'], $exportData['headers'], '營收報表_' . $filter_month);
}

// 財務戰情匯出
elseif ($type == 'finance') {
    $filter_month = $_GET['month'] ?? date('Y-m');
    
    // 訂單收入
    $orders = $pdo->prepare("
        SELECT o.*, u.name as user_name, p.name as package_name
        FROM orders o
        JOIN users u ON o.user_id = u.id
        JOIN packages p ON o.package_id = p.id
        WHERE DATE_FORMAT(o.created_at, '%Y-%m') = ?
        AND o.payment_status = 'verified'
        ORDER BY o.created_at DESC
    ");
    $orders->execute([$filter_month]);
    $order_records = $orders->fetchAll();
    
    $fieldMap = [
        'id' => '訂單編號',
        'user_name' => '學員',
        'package_name' => '方案',
        'amount' => '金額',
        'created_at' => '訂單時間',
    ];
    
    $transformer = function($field, $value, $record) {
        if ($field == 'amount') {
            return formatMoney($value);
        }
        if ($field == 'created_at') {
            return $value ? date('Y-m-d H:i', strtotime($value)) : '';
        }
        return $value;
    };
    
    $exportData = prepareExportData($order_records, $fieldMap, $transformer);
    exportToExcel($exportData['data'], $exportData['headers'], '財務戰情_訂單收入_' . $filter_month);
}

// 學生個別匯出
elseif ($type == 'student') {
    $student_id = intval($_GET['id'] ?? 0);
    
    $student = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'student'");
    $student->execute([$student_id]);
    $student_data = $student->fetch();
    
    if (!$student_data) {
        die('學生不存在');
    }
    
    // 查詢學生的所有課程記錄
    $records = $pdo->prepare("
        SELECT 
            b.*,
            s.start_time, s.end_time, s.duration_hours,
            c.name as coach_name,
            v.name as venue_name, v.region,
            t.total_revenue, t.coach_fee, t.venue_cost, t.company_profit
        FROM bookings b
        JOIN schedules s ON b.schedule_id = s.id
        JOIN users c ON s.coach_id = c.id
        JOIN venues v ON s.venue_id = v.id
        LEFT JOIN transactions t ON b.id = t.booking_id
        WHERE b.student_id = ?
        ORDER BY s.start_time DESC
    ");
    $records->execute([$student_id]);
    $booking_records = $records->fetchAll();
    
    $fieldMap = [
        'id' => '課程編號',
        'coach_name' => '教練',
        'venue_name' => '場地',
        'start_time' => '上課時間',
        'end_time' => '下課時間',
        'duration_hours' => '時數',
        'credits_deducted' => '扣除點數',
        'status' => '狀態',
        'booked_at' => '預約時間',
        'completed_at' => '完成時間',
    ];
    
    $statusMap = [
        'pending' => '待確認',
        'reserved' => '已預約',
        'confirmed' => '已確認',
        'in_progress' => '進行中',
        'completed' => '已完成',
        'cancelled' => '已取消',
        'rejected' => '已拒絕',
        'noshow' => '未出席',
    ];
    
    $transformer = function($field, $value, $record) use ($statusMap) {
        if ($field == 'status') {
            return $statusMap[$value] ?? $value;
        }
        if ($field == 'credits_deducted') {
            return formatMoney($value);
        }
        if (in_array($field, ['start_time', 'end_time', 'booked_at', 'completed_at'])) {
            return $value ? date('Y-m-d H:i', strtotime($value)) : '';
        }
        return $value;
    };
    
    $exportData = prepareExportData($booking_records, $fieldMap, $transformer);
    exportToExcel($exportData['data'], $exportData['headers'], '學生課程記錄_' . $student_data['name']);
}

// 教練個別匯出
elseif ($type == 'coach') {
    $coach_id = intval($_GET['id'] ?? 0);
    
    $coach = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'coach'");
    $coach->execute([$coach_id]);
    $coach_data = $coach->fetch();
    
    if (!$coach_data) {
        die('教練不存在');
    }
    
    // 查詢教練的所有課程記錄
    $records = $pdo->prepare("
        SELECT 
            b.*,
            s.start_time, s.end_time, s.duration_hours,
            st.name as student_name,
            v.name as venue_name, v.region,
            t.total_revenue, t.coach_fee, t.venue_cost, t.light_cost, t.company_profit
        FROM bookings b
        JOIN schedules s ON b.schedule_id = s.id
        JOIN users st ON b.student_id = st.id
        JOIN venues v ON s.venue_id = v.id
        LEFT JOIN transactions t ON b.id = t.booking_id
        WHERE s.coach_id = ?
        ORDER BY s.start_time DESC
    ");
    $records->execute([$coach_id]);
    $booking_records = $records->fetchAll();
    
    $fieldMap = [
        'id' => '課程編號',
        'student_name' => '學員',
        'venue_name' => '場地',
        'start_time' => '上課時間',
        'end_time' => '下課時間',
        'duration_hours' => '時數',
        'total_revenue' => '總收入',
        'venue_cost' => '場地費',
        'light_cost' => '燈光費',
        'coach_fee' => '教練費',
        'company_profit' => '公司利潤',
        'status' => '狀態',
        'completed_at' => '完成時間',
    ];
    
    $statusMap = [
        'pending' => '待確認',
        'reserved' => '已預約',
        'confirmed' => '已確認',
        'in_progress' => '進行中',
        'completed' => '已完成',
        'cancelled' => '已取消',
        'rejected' => '已拒絕',
        'noshow' => '未出席',
    ];
    
    $transformer = function($field, $value, $record) use ($statusMap) {
        if ($field == 'status') {
            return $statusMap[$value] ?? $value;
        }
        if (in_array($field, ['total_revenue', 'venue_cost', 'light_cost', 'coach_fee', 'company_profit'])) {
            return formatMoney($value);
        }
        if (in_array($field, ['start_time', 'end_time', 'completed_at'])) {
            return $value ? date('Y-m-d H:i', strtotime($value)) : '';
        }
        return $value;
    };
    
    $exportData = prepareExportData($booking_records, $fieldMap, $transformer);
    exportToExcel($exportData['data'], $exportData['headers'], '教練課程記錄_' . $coach_data['name']);
}

// 學員交易紀錄報表（補單扣款）
elseif ($type == 'student_transactions') {
    $filter_student = isset($_GET['student']) ? trim($_GET['student']) : '';
    $filter_month = $_GET['month'] ?? '';
    
    // 查詢補單扣款紀錄（含學員餘額）
    $sql = "
        SELECT mc.*, 
               s.name as student_name, s.username as student_username, s.phone as student_phone,
               s.credits as current_balance,
               a.name as admin_name
        FROM manual_charges mc
        JOIN users s ON mc.student_id = s.id
        JOIN users a ON mc.created_by = a.id
        WHERE 1=1
    ";
    $params = [];
    
    if ($filter_student) {
        $sql .= " AND (s.name LIKE ? OR s.username LIKE ?)";
        $params[] = "%$filter_student%";
        $params[] = "%$filter_student%";
    }
    if ($filter_month) {
        $sql .= " AND DATE_FORMAT(mc.created_at, '%Y-%m') = ?";
        $params[] = $filter_month;
    }
    
    $sql .= " ORDER BY mc.created_at DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $records = $stmt->fetchAll();
    
    $fieldMap = [
        'id' => '交易編號',
        'created_at' => '交易時間',
        'student_name' => '學員姓名',
        'student_username' => '帳號',
        'student_phone' => '電話',
        'amount' => '扣款點數',
        'current_balance' => '目前餘額',
        'reason' => '扣款原因',
        'description' => '備註說明',
        'admin_name' => '操作人員',
    ];
    
    $transformer = function($field, $value, $record) {
        if ($field == 'student_phone') {
            return excelText($value);
        }
        if ($field == 'amount') {
            return formatMoney($value);
        }
        if ($field == 'current_balance') {
            return formatMoney($value);
        }
        if ($field == 'created_at') {
            return $value ? date('Y-m-d H:i', strtotime($value)) : '';
        }
        return $value;
    };
    
    $exportData = prepareExportData($records, $fieldMap, $transformer);
    $filename = $filter_month ? '學員交易紀錄_' . $filter_month : '學員交易紀錄';
    exportToExcel($exportData['data'], $exportData['headers'], $filename);
}

// 全部學員交易紀錄報表（含預約扣款、補單扣款、取消退款、儲值、餘額）
elseif ($type == 'all_student_transactions') {
    $filter_search = isset($_GET['search']) ? trim($_GET['search']) : '';
    $filter_status = isset($_GET['status']) ? $_GET['status'] : 'all';
    
    // 篩選學員條件
    $student_where = "u.role = 'student'";
    $student_params = [];
    if ($filter_search) {
        $student_where .= " AND (u.name LIKE ? OR u.nickname LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)";
        $s = "%$filter_search%";
        $student_params = [$s, $s, $s, $s];
    }
    if ($filter_status === 'active') {
        $student_where .= " AND u.is_active = 1";
    } elseif ($filter_status === 'inactive') {
        $student_where .= " AND u.is_active = 0";
    }
    
    // 查詢所有符合條件學員的交易紀錄
    $sql = "
        SELECT 
            '預約扣款' as tx_type,
            u.name as student_name, u.username, u.phone as student_phone,
            u.credits as current_balance,
            b.credits_deducted as amount,
            CONCAT(coach.name, ' - ', v.name, ' ', DATE_FORMAT(s.start_time, '%m/%d %H:%i')) as description,
            b.booked_at as created_at,
            b.admin_note
        FROM bookings b
        JOIN users u ON b.student_id = u.id
        JOIN schedules s ON b.schedule_id = s.id
        JOIN users coach ON s.coach_id = coach.id
        JOIN venues v ON s.venue_id = v.id
        WHERE $student_where
          AND b.status NOT IN ('cancelled', 'rejected')
          AND (b.admin_note IS NULL OR b.admin_note NOT LIKE '%【補單】%')
        
        UNION ALL
        
        SELECT 
            '補單扣款' as tx_type,
            u.name as student_name, u.username, u.phone as student_phone,
            u.credits as current_balance,
            b.credits_deducted as amount,
            CONCAT(coach.name, ' - ', v.name, ' ', DATE_FORMAT(s.start_time, '%m/%d %H:%i')) as description,
            b.booked_at as created_at,
            b.admin_note
        FROM bookings b
        JOIN users u ON b.student_id = u.id
        JOIN schedules s ON b.schedule_id = s.id
        JOIN users coach ON s.coach_id = coach.id
        JOIN venues v ON s.venue_id = v.id
        WHERE $student_where
          AND b.status NOT IN ('cancelled', 'rejected')
          AND b.admin_note LIKE '%【補單】%'
        
        UNION ALL
        
        SELECT 
            '補單扣款（手動）' as tx_type,
            u.name as student_name, u.username, u.phone as student_phone,
            u.credits as current_balance,
            mc.amount,
            mc.reason as description,
            mc.created_at,
            mc.description as admin_note
        FROM manual_charges mc
        JOIN users u ON mc.student_id = u.id
        WHERE $student_where
        
        UNION ALL
        
        SELECT 
            '取消退款' as tx_type,
            u.name as student_name, u.username, u.phone as student_phone,
            u.credits as current_balance,
            b.credits_deducted as amount,
            CONCAT(coach.name, ' - ', v.name, ' ', DATE_FORMAT(s.start_time, '%m/%d %H:%i')) as description,
            b.cancelled_at as created_at,
            b.cancel_reason as admin_note
        FROM bookings b
        JOIN users u ON b.student_id = u.id
        JOIN schedules s ON b.schedule_id = s.id
        JOIN users coach ON s.coach_id = coach.id
        JOIN venues v ON s.venue_id = v.id
        WHERE $student_where
          AND b.status = 'cancelled'
        
        UNION ALL
        
        SELECT 
            '點數儲值' as tx_type,
            u.name as student_name, u.username, u.phone as student_phone,
            u.credits as current_balance,
            p.credit_amount as amount,
            CONCAT('購買 ', p.name) as description,
            o.created_at,
            o.transfer_note as admin_note
        FROM orders o
        JOIN users u ON o.user_id = u.id
        JOIN packages p ON o.package_id = p.id
        WHERE $student_where
          AND o.payment_status = 'verified'
        
        ORDER BY created_at DESC
    ";
    
    // 每個 UNION 分支都需要相同的 student_params
    $params = array_merge($student_params, $student_params, $student_params, $student_params, $student_params);
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $records = $stmt->fetchAll();
    
    $fieldMap = [
        'tx_type' => '交易類型',
        'created_at' => '交易時間',
        'student_name' => '學員姓名',
        'username' => '帳號',
        'student_phone' => '電話',
        'amount' => '點數',
        'current_balance' => '目前餘額',
        'description' => '說明',
        'admin_note' => '備註',
    ];
    
    $transformer = function($field, $value, $record) {
        if ($field == 'student_phone') {
            return excelText($value);
        }
        if ($field == 'amount') {
            return $value ? number_format((float)$value, 0) : '0';
        }
        if ($field == 'current_balance') {
            return number_format((float)$value, 0);
        }
        if ($field == 'created_at') {
            return $value ? date('Y-m-d H:i', strtotime($value)) : '';
        }
        return $value;
    };
    
    $exportData = prepareExportData($records, $fieldMap, $transformer);
    exportToExcel($exportData['data'], $exportData['headers'], '學員交易紀錄報表');
}

// 單一學員交易紀錄報表
elseif ($type == 'single_student_transactions') {
    $student_id = intval($_GET['id'] ?? 0);
    
    $student = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'student'");
    $student->execute([$student_id]);
    $student_data = $student->fetch();
    
    if (!$student_data) {
        die('學生不存在');
    }
    
    $sql = "
        SELECT 
            CASE WHEN b.admin_note LIKE '%【補單】%' THEN '補單扣款' ELSE '預約扣款' END as tx_type,
            b.booked_at as created_at,
            b.credits_deducted as amount,
            CONCAT(coach.name, ' - ', v.name, ' ', DATE_FORMAT(s.start_time, '%m/%d %H:%i')) as description,
            b.admin_note as note
        FROM bookings b
        JOIN schedules s ON b.schedule_id = s.id
        JOIN users coach ON s.coach_id = coach.id
        JOIN venues v ON s.venue_id = v.id
        WHERE b.student_id = ? AND b.status NOT IN ('cancelled', 'rejected')
        
        UNION ALL
        
        SELECT 
            '補單扣款（手動）' as tx_type,
            mc.created_at,
            mc.amount,
            mc.reason as description,
            mc.description as note
        FROM manual_charges mc
        WHERE mc.student_id = ?
        
        UNION ALL
        
        SELECT 
            '取消退款' as tx_type,
            b.cancelled_at as created_at,
            b.credits_deducted as amount,
            CONCAT(coach.name, ' - ', v.name, ' ', DATE_FORMAT(s.start_time, '%m/%d %H:%i')) as description,
            b.cancel_reason as note
        FROM bookings b
        JOIN schedules s ON b.schedule_id = s.id
        JOIN users coach ON s.coach_id = coach.id
        JOIN venues v ON s.venue_id = v.id
        WHERE b.student_id = ? AND b.status = 'cancelled'
        
        UNION ALL
        
        SELECT 
            '點數儲值' as tx_type,
            o.created_at,
            p.credit_amount as amount,
            CONCAT('購買 ', p.name) as description,
            o.transfer_note as note
        FROM orders o
        JOIN packages p ON o.package_id = p.id
        WHERE o.user_id = ? AND o.payment_status = 'verified'
        
        ORDER BY created_at DESC
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$student_id, $student_id, $student_id, $student_id]);
    $records = $stmt->fetchAll();
    
    $fieldMap = [
        'tx_type' => '交易類型',
        'created_at' => '交易時間',
        'amount' => '點數',
        'description' => '說明',
        'note' => '備註',
    ];
    
    $balance = (float)$student_data['credits'];
    
    $transformer = function($field, $value, $record) {
        if ($field == 'amount') {
            return $value ? number_format((float)$value, 0) : '0';
        }
        if ($field == 'created_at') {
            return $value ? date('Y-m-d H:i', strtotime($value)) : '';
        }
        return $value;
    };
    
    $exportData = prepareExportData($records, $fieldMap, $transformer);
    
    // 在最後加一行餘額
    $exportData['data'][] = ['', '', '', '', ''];
    $exportData['data'][] = ['目前餘額', '', number_format($balance, 0), $student_data['name'] . ' (' . $student_data['username'] . ')', ''];
    
    exportToExcel($exportData['data'], $exportData['headers'], '學員交易紀錄_' . $student_data['name']);
}

else {
    die('無效的匯出類型');
}
?>
