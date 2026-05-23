<?php
require_once '../config.php';
requireRole('admin');

$tab = $_GET['tab'] ?? 'bank';
$valid_tabs = ['bank','packages','venues','students','coaches','faq','blocks','referral','hp_hero','hp_enroll','hp_info','smtp'];
if (!in_array($tab, $valid_tabs)) $tab = 'bank';

$tab_titles = [
    'bank' => '基本設定', 'packages' => '課程方案', 'venues' => '場地管理',
    'students' => '學員管理', 'coaches' => '教練管理',
    'faq' => '常見問題', 'blocks' => '服務卡片', 'referral' => '註冊來源',
    'hp_hero' => '主視覺與數據', 'hp_enroll' => '招生資訊', 'hp_info' => '聯絡與標題',
    'smtp' => '郵件設定',
];
$page_title = $tab_titles[$tab] ?? '系統設定';
$message = '';
$error = '';

// 處理各種 POST 請求
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';
    
    try {
        // 更新系統設定
        if (isset($_POST['update_settings'])) {
            $pdo->beginTransaction();
            foreach ($_POST['settings'] as $key => $value) {
                $stmt = $pdo->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_name) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
                $stmt->execute([$key, $value, $key, $value]);
            }
            $pdo->commit();
            $message = "系統設定已更新！";
        }
        
        // 管理課程方案
        elseif ($action == 'manage_package') {
            if (isset($_POST['delete_id'])) {
                $pdo->prepare("UPDATE packages SET is_active = 0 WHERE id = ?")->execute([$_POST['delete_id']]);
                $message = "方案已下架";
            } else {
                $bg_image = handleImageUpload('background_image', 'package');
                // 點數與價格 1:1，自動設定
                $price = intval($_POST['price']);
                $credit_amount = $price; // 1:1 比例
                $stmt = $pdo->prepare("INSERT INTO packages (name, price, credit_amount, description, background_image) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$_POST['name'], $price, $credit_amount, $_POST['description'], $bg_image]);
                $message = "方案已新增（點數自動設為 $credit_amount 點）";
            }
        }
        
        // 管理場地
        elseif ($action == 'manage_venue') {
            if (isset($_POST['delete_id'])) {
                $pdo->prepare("UPDATE venues SET is_active = 0 WHERE id = ?")->execute([$_POST['delete_id']]);
                $message = "場地已停用";
            } else {
                $stmt = $pdo->prepare("INSERT INTO venues (region, name, address, hourly_rate, light_fee) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$_POST['region'] ?? 'north', $_POST['name'], $_POST['address'] ?? '', $_POST['hourly_rate'] ?? 0, $_POST['light_fee'] ?? 0]);
                $venue_id = $pdo->lastInsertId();
                // 建立時段費率（含燈光時段設定）
                $day_start = $_POST['day_start'] ?? '06:00';
                $day_end = $_POST['day_end'] ?? '18:00';
                $hourly = $_POST['hourly_rate'] ?? 0;
                $light = $_POST['light_fee'] ?? 0;
                $pdo->prepare("INSERT INTO venue_time_rates (venue_id, day_start, day_end, day_hourly_rate, day_light_fee, night_hourly_rate, night_light_fee) VALUES (?, ?, ?, ?, 0, ?, ?)")
                    ->execute([$venue_id, $day_start, $day_end, $hourly, $hourly, $light]);
                $message = "場地已新增";
            }
        }
        
        // 新增/更新場地尖峰時段
        elseif ($action == 'manage_peak_period') {
            $venue_id = intval($_POST['venue_id']);
            
            if (isset($_POST['delete_period_id'])) {
                // 刪除時段
                $pdo->prepare("DELETE FROM venue_peak_periods WHERE id = ? AND venue_id = ?")
                    ->execute([$_POST['delete_period_id'], $venue_id]);
                $message = "時段已刪除";
            } else {
                // 新增時段
                $start_time = $_POST['start_time'];
                $end_time = $_POST['end_time'];
                
                // 驗證時間範圍
                if ($start_time >= $end_time) {
                    $error = '結束時間必須晚於開始時間';
                } else {
                    $stmt = $pdo->prepare("
                        INSERT INTO venue_peak_periods 
                        (venue_id, period_name, start_time, end_time, is_peak, peak_surcharge, sort_order)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $venue_id,
                        $_POST['period_name'] ?? '',
                        $start_time,
                        $end_time,
                        intval($_POST['is_peak'] ?? 1),
                        floatval($_POST['peak_surcharge'] ?? 0),
                        intval($_POST['sort_order'] ?? 0)
                    ]);
                    $message = "時段已新增";
                }
            }
        }
        
        // 更新場地退費機制
        elseif ($action == 'update_venue_refund') {
            $venue_id = intval($_POST['venue_id']);
            $refund_days_venue = intval($_POST['refund_days_venue'] ?? 0);
            $refund_days_light = intval($_POST['refund_days_light'] ?? 0);
            $refund_days_peak  = intval($_POST['refund_days_peak'] ?? 0);
            $pdo->prepare("UPDATE venues SET refund_days_venue = ?, refund_days_light = ?, refund_days_peak = ? WHERE id = ?")
                ->execute([$refund_days_venue, $refund_days_light, $refund_days_peak, $venue_id]);
            $message = "退費機制已更新";
        }
        
        // 更新場地時段費率（舊版，保留向下相容）
        elseif ($action == 'update_venue_rates') {
            $venue_id = intval($_POST['venue_id']);
            $day_start = $_POST['day_start'] ?: '06:00';
            $day_end = $_POST['day_end'] ?: '18:00';
            
            // 驗證時間範圍：結束時間不能早於開始時間
            if ($day_start >= $day_end) {
                $error = '日間結束時間必須晚於開始時間（例如：19:00 ~ 7:00 是無效的）';
            } else {
            $stmt = $pdo->prepare("
                INSERT INTO venue_time_rates (venue_id, day_start, day_end, day_hourly_rate, day_light_fee, night_hourly_rate, night_light_fee)
                VALUES (?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE 
                    day_start = VALUES(day_start),
                    day_end = VALUES(day_end),
                    day_hourly_rate = VALUES(day_hourly_rate),
                    day_light_fee = VALUES(day_light_fee),
                    night_hourly_rate = VALUES(night_hourly_rate),
                    night_light_fee = VALUES(night_light_fee)
            ");
            $stmt->execute([
                $venue_id,
                $day_start,
                $day_end,
                floatval($_POST['day_hourly_rate']),
                floatval($_POST['day_light_fee']),
                floatval($_POST['night_hourly_rate']),
                floatval($_POST['night_light_fee'])
            ]);
            $message = "場地時段費率已更新";
            }
        }
        
        // 重設密碼
        elseif ($action == 'reset_password') {
            $hash = password_hash($_POST['new_password'], PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$hash, $_POST['user_id']]);
            $message = "密碼已重設";
        }
        
        // 更新用戶備註
        elseif ($action == 'update_note') {
            $pdo->prepare("UPDATE users SET admin_note = ? WHERE id = ?")->execute([$_POST['admin_note'], $_POST['user_id']]);
            $message = "備註已更新";
        }
        
        // 停權/恢復學員
        elseif ($action == 'toggle_student_status') {
            $user_id = intval($_POST['user_id']);
            $current_status = intval($_POST['current_status']);
            $new_status = $current_status ? 0 : 1;
            $pdo->prepare("UPDATE users SET is_active = ? WHERE id = ? AND role = 'student'")->execute([$new_status, $user_id]);
            $message = $new_status ? "學員已恢復" : "學員已停權";
        }
        
        // 刪除用戶
        elseif ($action == 'delete_user') {
            $user_id = intval($_POST['user_id']);
            // 檢查是否有預約紀錄
            $check = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE student_id = ?");
            $check->execute([$user_id]);
            if ($check->fetchColumn() > 0) {
                $pdo->prepare("UPDATE users SET is_active = 0 WHERE id = ?")->execute([$user_id]);
                $message = "用戶已停用（有預約紀錄，不能刪除）";
            } else {
                $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$user_id]);
                $message = "用戶已刪除";
            }
        }
        
        // 更新用戶資料
        elseif ($action == 'update_user') {
            $user_id = intval($_POST['user_id']);
            $pdo->prepare("UPDATE users SET name = ?, email = ?, phone = ?, role = ?, credits = ? WHERE id = ?")
                ->execute([$_POST['name'], $_POST['email'], $_POST['phone'] ?? '', $_POST['role'], intval($_POST['credits']), $user_id]);
            $message = "用戶資料已更新";
        }
        
        // 審核教練
        elseif ($action == 'approve_coach') {
            $coach_id = intval($_POST['coach_id']);
            $base_rate = floatval($_POST['base_hourly_rate'] ?? 0);
            $coach_level = trim($_POST['coach_level'] ?? '');
            $pdo->prepare("UPDATE users SET is_approved = 1 WHERE id = ? AND role = 'coach'")->execute([$coach_id]);
            $pdo->prepare("UPDATE coach_profiles SET base_hourly_rate = ?, coach_level = ? WHERE user_id = ?")->execute([$base_rate, $coach_level, $coach_id]);
            $message = "教練已審核通過";
        }
        elseif ($action == 'reject_coach') {
            $coach_id = intval($_POST['coach_id']);
            $pdo->prepare("UPDATE users SET is_active = 0 WHERE id = ? AND role = 'coach'")->execute([$coach_id]);
            $message = "教練申請已拒絕";
        }
        
        // 重置首頁背景圖為預設
        elseif ($action == 'reset_hero_bg') {
            $pdo->prepare("DELETE FROM site_settings WHERE setting_key = 'hero_bg_image_file'")->execute();
            $message = "背景圖片已恢復預設";
        }
        
        // 更新首頁區塊設定（批量 key-value）
        elseif ($action == 'update_homepage_settings') {
            $prefix = $_POST['settings_prefix'] ?? '';
            $upsert = $pdo->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_name) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
            
            // 處理圖片上傳
            if (!empty($_FILES['hero_logo_upload']['name'])) {
                $logo_file = handleImageUpload('hero_logo_upload', 'homepage');
                if ($logo_file) {
                    $upsert->execute(['hero_logo_file', $logo_file, 'hero_logo_file']);
                }
            }
            if (!empty($_FILES['hero_bg_upload']['name'])) {
                $bg_file = handleImageUpload('hero_bg_upload', 'homepage');
                if ($bg_file) {
                    $upsert->execute(['hero_bg_image_file', $bg_file, 'hero_bg_image_file']);
                }
            }
            
            foreach ($_POST as $k => $v) {
                if (strpos($k, 'ss_') === 0) {
                    $real_key = substr($k, 3); // remove ss_ prefix
                    $upsert->execute([$real_key, trim($v), $real_key]);
                }
            }
            $message = "設定已儲存";
        }
        
        // 手動調整學員點數
        elseif ($action == 'adjust_credits') {
            $user_id = intval($_POST['user_id']);
            $adjustment = intval($_POST['adjustment']);
            $reason = trim($_POST['reason'] ?? '');
            
            if ($adjustment != 0 && $reason) {
                $pdo->prepare("UPDATE users SET credits = credits + ? WHERE id = ? AND role = 'student'")
                    ->execute([$adjustment, $user_id]);
                
                // 記錄調整歷史（可選，如果有 credit_adjustments 表）
                $action_type = $adjustment > 0 ? '增加' : '扣除';
                $message = "已{$action_type} " . abs($adjustment) . " 點數（原因：{$reason}）";
            } else {
                $error = "請填寫調整金額和原因";
            }
        }
        
        // 補單：管理員為課程補建預約記錄（自動計算費用拆分、需學員簽到）
        elseif ($action == 'manual_booking') {
            $student_id = intval($_POST['manual_student_id']);
            $coach_id = intval($_POST['manual_coach_id']);
            $venue_id = intval($_POST['manual_venue_id']);
            $class_date = $_POST['manual_date'] ?? '';
            $start_time_str = $_POST['manual_start_time'] ?? '';
            $end_time_str = $_POST['manual_end_time'] ?? '';
            $manual_note = trim($_POST['manual_note'] ?? '');
            $skip_signin = !empty($_POST['manual_skip_signin']); // 管理員可勾選「直接標記完成」
            
            if (!$student_id || !$coach_id || !$venue_id || !$class_date || !$start_time_str || !$end_time_str) {
                $error = '補單資料不完整，請填寫所有必填欄位';
            } else {
                $start_dt = "$class_date $start_time_str:00";
                $end_dt = "$class_date $end_time_str:00";
                $duration = round((strtotime($end_dt) - strtotime($start_dt)) / 3600, 2);
                
                if ($duration <= 0) {
                    $error = '結束時間必須晚於開始時間';
                } else {
                    try {
                        $pdo->beginTransaction();
                        
                        // 自動計算費用拆分
                        $rate_stmt = $pdo->prepare("SELECT COALESCE(base_hourly_rate, 1500) FROM coach_profiles WHERE user_id = ?");
                        $rate_stmt->execute([$coach_id]);
                        $hourly_rate = (float)$rate_stmt->fetchColumn() ?: 1500;
                        $coach_fee = round($hourly_rate * $duration, 2);
                        
                        $venue_cost = calculateVenueFee($venue_id, $start_dt, $duration);
                        $venue_fee = (float)$venue_cost['venue_fee'];
                        $light_fee = (float)$venue_cost['light_fee'];
                        $peak_surcharge = (float)($venue_cost['peak_surcharge'] ?? 0);
                        $total_cost = round($coach_fee + $venue_fee + $light_fee + $peak_surcharge, 2);
                        
                        // 檢查學員點數
                        $stu_stmt = $pdo->prepare("SELECT credits FROM users WHERE id = ?");
                        $stu_stmt->execute([$student_id]);
                        $stu_credits = (float)$stu_stmt->fetchColumn();
                        if ($stu_credits < $total_cost) {
                            throw new Exception("學員點數不足（需要 {$total_cost} 點，目前 {$stu_credits} 點）");
                        }
                        
                        // 建立 schedule 記錄（儲存費用拆分）
                        $pdo->prepare("INSERT INTO schedules (coach_id, venue_id, start_time, end_time, duration_hours, venue_fee, light_fee, total_fee, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'booked')")
                            ->execute([$coach_id, $venue_id, $start_dt, $end_dt, $duration, $venue_fee, $light_fee, $total_cost]);
                        $sched_id = $pdo->lastInsertId();
                        
                        // 決定狀態：預設需學員簽到，24小時後自動完成
                        if ($skip_signin) {
                            $b_status = 'completed';
                            $confirmed_at = date('Y-m-d H:i:s');
                            $completed_at = date('Y-m-d H:i:s');
                            $signin_expires = null;
                        } else {
                            $b_status = 'pending_signin';
                            $confirmed_at = date('Y-m-d H:i:s');
                            $completed_at = null;
                            $signin_expires = date('Y-m-d H:i:s', time() + 86400); // +24hr
                        }
                        
                        // 建立 booking 記錄（含費用拆分）
                        $pdo->prepare("INSERT INTO bookings (schedule_id, student_id, credits_deducted, coach_fee, venue_fee, light_fee, peak_surcharge, status, confirmed_at, completed_at, signin_expires_at, admin_note, booked_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())")
                            ->execute([$sched_id, $student_id, $total_cost, $coach_fee, $venue_fee, $light_fee, $peak_surcharge, $b_status, $confirmed_at, $completed_at, $signin_expires, $manual_note ? "【補單】$manual_note" : '【補單】管理員手動補建']);
                        $new_booking_id = $pdo->lastInsertId();
                        
                        // 扣除學員點數
                        $pdo->prepare("UPDATE users SET credits = credits - ? WHERE id = ?")->execute([$total_cost, $student_id]);
                        
                        $pdo->commit();
                        
                        // 通知學員
                        $breakdown = "教練費 $" . number_format($coach_fee) . " + 場地費 $" . number_format($venue_fee) . " + 燈光費 $" . number_format($light_fee);
                        if ($peak_surcharge > 0) $breakdown .= " + 尖峰使用費 $" . number_format($peak_surcharge);
                        
                        if ($b_status == 'pending_signin') {
                            sendNotification($student_id, 'system', '補單待簽到',
                                "管理員為您補建了一筆課程（{$breakdown}，共扣除 " . number_format($total_cost) . " 點），請於 24 小時內簽到確認，否則系統將自動標記為完成。",
                                '/student/signin.php?booking_id=' . $new_booking_id);
                            $message = "補單成功！已扣除 " . number_format($total_cost) . " 點（{$breakdown}）。已通知學員於 24 小時內簽到。";
                        } else {
                            $message = "補單成功！已扣除 " . number_format($total_cost) . " 點（{$breakdown}），狀態：已完成。";
                        }
                    } catch (Exception $e) {
                        if ($pdo->inTransaction()) $pdo->rollBack();
                        $error = '補單失敗: ' . $e->getMessage();
                    }
                }
            }
        }
        
        // 管理 FAQ
        elseif ($action == 'add_faq') {
            $pdo->prepare("INSERT INTO faqs (question, answer, sort_order) VALUES (?, ?, ?)")
                ->execute([$_POST['question'], $_POST['answer'], intval($_POST['sort_order'] ?? 0)]);
            $message = "FAQ 已新增";
        }
        elseif ($action == 'update_faq') {
            $pdo->prepare("UPDATE faqs SET question = ?, answer = ?, sort_order = ? WHERE id = ?")
                ->execute([$_POST['question'], $_POST['answer'], intval($_POST['sort_order'] ?? 0), intval($_POST['faq_id'])]);
            $message = "FAQ 已更新";
        }
        elseif ($action == 'toggle_faq') {
            $pdo->prepare("UPDATE faqs SET is_active = NOT is_active WHERE id = ?")->execute([$_POST['faq_id']]);
            $message = "FAQ 狀態已更新";
        }
        elseif ($action == 'delete_faq') {
            $pdo->prepare("DELETE FROM faqs WHERE id = ?")->execute([$_POST['faq_id']]);
            $message = "FAQ 已刪除";
        }
        elseif ($action == 'pin_faq') {
            $pdo->prepare("UPDATE faqs SET is_pinned = NOT is_pinned WHERE id = ?")->execute([$_POST['faq_id']]);
            $message = "FAQ 置頂狀態已更新";
        }
        
        // 管理首頁區塊
        elseif ($action == 'add_homepage_block') {
            $pdo->prepare("INSERT INTO homepage_blocks (title, description, icon, color, link_url, link_text, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)")
                ->execute([$_POST['title'], $_POST['description'], $_POST['icon'] ?? 'fa-star', $_POST['color'] ?? 'green', $_POST['link_url'] ?: null, $_POST['link_text'] ?: null, intval($_POST['sort_order'] ?? 0)]);
            $message = "首頁區塊已新增";
        }
        elseif ($action == 'delete_homepage_block') {
            $pdo->prepare("DELETE FROM homepage_blocks WHERE id = ?")->execute([$_POST['block_id']]);
            $message = "首頁區塊已刪除";
        }
        
        // 管理如何認識我們
        elseif ($action == 'add_referral') {
            $pdo->prepare("INSERT INTO referral_sources (name, sort_order) VALUES (?, ?)")
                ->execute([$_POST['name'], intval($_POST['sort_order'] ?? 0)]);
            $message = "來源選項已新增";
        }
        elseif ($action == 'delete_referral') {
            $pdo->prepare("DELETE FROM referral_sources WHERE id = ?")->execute([$_POST['referral_id']]);
            $message = "來源選項已刪除";
        }
        
        // 管理公告類型
        elseif ($action == 'add_announcement_type') {
            $pdo->prepare("INSERT INTO announcement_types (name, slug, color, icon, sort_order) VALUES (?, ?, ?, ?, ?)")
                ->execute([$_POST['name'], $_POST['slug'], $_POST['color'] ?? 'blue', $_POST['icon'] ?? 'fa-info-circle', intval($_POST['sort_order'] ?? 0)]);
            $message = "公告類型已新增";
        }
        elseif ($action == 'delete_announcement_type') {
            $pdo->prepare("DELETE FROM announcement_types WHERE id = ?")->execute([$_POST['type_id']]);
            $message = "公告類型已刪除";
        }
        
        // 管理 CTA 按鈕
        elseif ($action == 'add_cta_button') {
            $pdo->prepare("INSERT INTO homepage_cta_buttons (button_text, button_url, button_style, button_icon, sort_order) VALUES (?, ?, ?, ?, ?)")
                ->execute([$_POST['button_text'], $_POST['button_url'], $_POST['button_style'] ?? 'primary', $_POST['button_icon'] ?? 'fa-arrow-right', intval($_POST['sort_order'] ?? 0)]);
            $message = "CTA 按鈕已新增";
        }
        elseif ($action == 'update_cta_button') {
            $pdo->prepare("UPDATE homepage_cta_buttons SET button_text = ?, button_url = ?, button_style = ?, button_icon = ?, sort_order = ? WHERE id = ?")
                ->execute([$_POST['button_text'], $_POST['button_url'], $_POST['button_style'], $_POST['button_icon'], intval($_POST['sort_order']), intval($_POST['button_id'])]);
            $message = "CTA 按鈕已更新";
        }
        elseif ($action == 'delete_cta_button') {
            $pdo->prepare("DELETE FROM homepage_cta_buttons WHERE id = ?")->execute([intval($_POST['button_id'])]);
            $message = "CTA 按鈕已刪除";
        }
        elseif ($action == 'toggle_cta_button') {
            $pdo->prepare("UPDATE homepage_cta_buttons SET is_active = NOT is_active WHERE id = ?")->execute([intval($_POST['button_id'])]);
            $message = "CTA 按鈕狀態已更新";
        }
        
        // 管理 9 宮格項目
        elseif ($action == 'add_grid_item') {
            $pdo->prepare("INSERT INTO homepage_grid_items (title, description, icon, color, link_url, grid_position) VALUES (?, ?, ?, ?, ?, ?)")
                ->execute([$_POST['title'], $_POST['description'], $_POST['icon'] ?? 'fa-star', $_POST['color'] ?? 'blue', $_POST['link_url'], intval($_POST['grid_position'])]);
            $message = "9 宮格項目已新增";
        }
        elseif ($action == 'update_grid_item') {
            $pdo->prepare("UPDATE homepage_grid_items SET title = ?, description = ?, icon = ?, color = ?, link_url = ?, grid_position = ? WHERE id = ?")
                ->execute([$_POST['title'], $_POST['description'], $_POST['icon'], $_POST['color'], $_POST['link_url'], intval($_POST['grid_position']), intval($_POST['item_id'])]);
            $message = "9 宮格項目已更新";
        }
        elseif ($action == 'delete_grid_item') {
            $pdo->prepare("DELETE FROM homepage_grid_items WHERE id = ?")->execute([intval($_POST['item_id'])]);
            $message = "9 宮格項目已刪除";
        }
        elseif ($action == 'toggle_grid_item') {
            $pdo->prepare("UPDATE homepage_grid_items SET is_active = NOT is_active WHERE id = ?")->execute([intval($_POST['item_id'])]);
            $message = "9 宮格項目狀態已更新";
        }
        
        // 設定教練費用
        elseif ($action == 'set_coach_pricing') {
            $coach_id = intval($_POST['coach_id']);
            $base_rate = floatval($_POST['base_hourly_rate']);
            $coach_level = trim($_POST['coach_level'] ?? '');
            
            // 先檢查是否有 coach_profiles 記錄
            $check = $pdo->prepare("SELECT COUNT(*) FROM coach_profiles WHERE user_id = ?");
            $check->execute([$coach_id]);
            if ($check->fetchColumn() > 0) {
                $pdo->prepare("UPDATE coach_profiles SET base_hourly_rate = ?, coach_level = ? WHERE user_id = ?")
                    ->execute([$base_rate, $coach_level, $coach_id]);
            } else {
                $pdo->prepare("INSERT INTO coach_profiles (user_id, base_hourly_rate, coach_level) VALUES (?, ?, ?)")
                    ->execute([$coach_id, $base_rate, $coach_level]);
            }
            $message = "教練等級與費用已更新";
        }
        
    } catch (Exception $e) { 
        $error = $e->getMessage(); 
        if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    }
    
    // POST 後重導回同一個 tab，避免重複提交
    $redirect_tab = $_POST['_redirect_tab'] ?? $tab;
    if ($message) {
        $_SESSION['flash_message'] = $message;
    }
    if ($error) {
        $_SESSION['flash_error'] = $error;
    }
    header("Location: settings.php?tab=" . urlencode($redirect_tab));
    exit;
}

// 讀取 flash 訊息
if (!empty($_SESSION['flash_message'])) {
    $message = $_SESSION['flash_message'];
    unset($_SESSION['flash_message']);
}
if (!empty($_SESSION['flash_error'])) {
    $error = $_SESSION['flash_error'];
    unset($_SESSION['flash_error']);
}

// 讀取資料
try {
    $settings = $pdo->query("SELECT setting_key, setting_value FROM site_settings")->fetchAll(PDO::FETCH_KEY_PAIR);
    // 讀取場地資料（含時段費率和尖峰時段）
    $venues = $pdo->query("
        SELECT v.*, 
               vtr.day_start, 
               vtr.day_end, 
               vtr.day_hourly_rate, 
               vtr.day_light_fee, 
               vtr.night_hourly_rate, 
               vtr.night_light_fee
        FROM venues v
        LEFT JOIN venue_time_rates vtr ON v.id = vtr.venue_id
        WHERE v.is_active = 1 ORDER BY v.region, v.name
    ")->fetchAll();
    
    // 讀取每個場地的尖峰時段
    $venue_peak_periods = [];
    foreach ($venues as $v) {
        $stmt = $pdo->prepare("
            SELECT * FROM venue_peak_periods 
            WHERE venue_id = ? AND is_active = 1 
            ORDER BY sort_order, start_time
        ");
        $stmt->execute([$v['id']]);
        $venue_peak_periods[$v['id']] = $stmt->fetchAll();
    }
    $packages = $pdo->query("SELECT * FROM packages WHERE is_active = 1 ORDER BY sort_order, price")->fetchAll();
    $cta_buttons = $pdo->query("SELECT * FROM homepage_cta_buttons ORDER BY sort_order, id")->fetchAll();
    $grid_items = $pdo->query("SELECT * FROM homepage_grid_items ORDER BY grid_position, id")->fetchAll();
    // === 學員：分頁 + 搜尋 ===
    $per_page = 15;
    $sq = trim($_GET['sq'] ?? '');
    $sp = max(1, intval($_GET['sp'] ?? 1));
    $student_where = "u.role = 'student'";
    $student_params = [];
    if ($sq !== '') {
        $student_where .= " AND (u.name LIKE ? OR u.nickname LIKE ? OR u.username LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)";
        $like = '%' . $sq . '%';
        $student_params = [$like, $like, $like, $like, $like];
    }
    $cnt_stmt = $pdo->prepare("SELECT COUNT(*) FROM users u WHERE $student_where");
    $cnt_stmt->execute($student_params);
    $student_total = $cnt_stmt->fetchColumn();
    $student_pages = max(1, ceil($student_total / $per_page));
    if ($sp > $student_pages) $sp = $student_pages;
    $student_offset = ($sp - 1) * $per_page;
    $s_stmt = $pdo->prepare("SELECT u.*, 
                             (SELECT COUNT(*) FROM bookings b WHERE b.student_id = u.id AND b.status NOT IN ('cancelled', 'rejected')) as total_bookings,
                             (SELECT COUNT(*) FROM bookings b WHERE b.student_id = u.id AND b.status = 'completed') as completed_count,
                             (SELECT COUNT(*) FROM bookings b WHERE b.student_id = u.id AND b.status = 'pending') as pending_count,
                             (SELECT COUNT(*) FROM bookings b WHERE b.student_id = u.id AND b.status IN ('cancelled', 'rejected')) as cancelled_count
                             FROM users u WHERE $student_where ORDER BY u.id DESC LIMIT $per_page OFFSET $student_offset");
    $s_stmt->execute($student_params);
    $students = $s_stmt->fetchAll();

    // 為每個學員載入詳細記錄
    $student_records = [];
    foreach ($students as $s) {
        $sid = $s['id'];
        // 儲值紀錄（最近20筆）
        $student_records[$sid]['orders'] = $pdo->prepare("
            SELECT o.*, p.name as package_name, p.credit_amount 
            FROM orders o 
            LEFT JOIN packages p ON o.package_id = p.id 
            WHERE o.user_id = ? 
            ORDER BY o.created_at DESC LIMIT 20
        ");
        $student_records[$sid]['orders']->execute([$sid]);
        $student_records[$sid]['orders'] = $student_records[$sid]['orders']->fetchAll();

        // 完成課程紀錄（最近20筆）
        $student_records[$sid]['completed'] = $pdo->prepare("
            SELECT b.*, s.start_time, s.end_time, s.duration_hours,
                   u.nickname as coach_nickname, u.name as coach_name,
                   v.name as venue_name
            FROM bookings b
            JOIN schedules s ON b.schedule_id = s.id
            JOIN users u ON s.coach_id = u.id
            JOIN venues v ON s.venue_id = v.id
            WHERE b.student_id = ? AND b.status = 'completed'
            ORDER BY s.start_time DESC LIMIT 20
        ");
        $student_records[$sid]['completed']->execute([$sid]);
        $student_records[$sid]['completed'] = $student_records[$sid]['completed']->fetchAll();

        // 取消/退費紀錄（最近20筆）
        $student_records[$sid]['cancelled'] = $pdo->prepare("
            SELECT b.*, b.credits_deducted, s.start_time, s.end_time, s.duration_hours,
                   u.nickname as coach_nickname, u.name as coach_name,
                   v.name as venue_name
            FROM bookings b
            JOIN schedules s ON b.schedule_id = s.id
            JOIN users u ON s.coach_id = u.id
            JOIN venues v ON s.venue_id = v.id
            WHERE b.student_id = ? AND b.status IN ('cancelled', 'rejected')
            ORDER BY b.cancelled_at DESC LIMIT 20
        ");
        $student_records[$sid]['cancelled']->execute([$sid]);
        $student_records[$sid]['cancelled'] = $student_records[$sid]['cancelled']->fetchAll();
    }

    // 補單用：教練列表和場地列表
    $all_coaches = $pdo->query("SELECT u.id, u.name, u.nickname, COALESCE(cp.base_hourly_rate, 0) as hourly_rate FROM users u LEFT JOIN coach_profiles cp ON u.id = cp.user_id WHERE u.role = 'coach' AND u.is_active = 1 AND u.is_approved = 1 ORDER BY u.name")->fetchAll();
    $all_venues = $pdo->query("SELECT id, name, region FROM venues WHERE is_active = 1 ORDER BY region, name")->fetchAll();

    // === 教練：分頁 + 搜尋 ===
    $cq = trim($_GET['cq'] ?? '');
    $cp_page = max(1, intval($_GET['cp'] ?? 1));
    $coach_where = "u.role = 'coach' AND u.is_active = 1";
    $coach_params = [];
    if ($cq !== '') {
        $coach_where .= " AND (u.name LIKE ? OR u.nickname LIKE ? OR u.username LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR cp.specialty LIKE ?)";
        $like_c = '%' . $cq . '%';
        $coach_params = [$like_c, $like_c, $like_c, $like_c, $like_c, $like_c];
    }
    $cc_stmt = $pdo->prepare("SELECT COUNT(*) FROM users u LEFT JOIN coach_profiles cp ON u.id = cp.user_id WHERE $coach_where");
    $cc_stmt->execute($coach_params);
    $coach_total = $cc_stmt->fetchColumn();
    $coach_pages = max(1, ceil($coach_total / $per_page));
    if ($cp_page > $coach_pages) $cp_page = $coach_pages;
    $coach_offset = ($cp_page - 1) * $per_page;
    $c_stmt = $pdo->prepare("SELECT u.*, cp.specialty, cp.coach_level, cp.base_hourly_rate, cp.years_experience,
                            cp.bio, cp.certifications, cp.achievements,
                            (SELECT COUNT(*) FROM bookings b JOIN schedules s ON b.schedule_id = s.id WHERE s.coach_id = u.id AND b.status NOT IN ('cancelled','rejected')) as booking_count,
                            (SELECT COUNT(*) FROM bookings b JOIN schedules s ON b.schedule_id = s.id WHERE s.coach_id = u.id AND b.status = 'completed') as completed_count,
                            (SELECT COUNT(*) FROM bookings b JOIN schedules s ON b.schedule_id = s.id WHERE s.coach_id = u.id AND b.status = 'pending') as pending_count,
                            (SELECT COUNT(*) FROM bookings b JOIN schedules s ON b.schedule_id = s.id WHERE s.coach_id = u.id AND b.status IN ('cancelled','rejected')) as cancelled_count
                            FROM users u 
                            LEFT JOIN coach_profiles cp ON u.id = cp.user_id 
                            WHERE $coach_where ORDER BY u.id DESC LIMIT $per_page OFFSET $coach_offset");
    $c_stmt->execute($coach_params);
    $coaches = $c_stmt->fetchAll();
    
    // 待審核教練
    $pending_coaches = $pdo->query("SELECT u.*, cp.specialty, cp.bio, cp.years_experience, cp.certifications
                                    FROM users u 
                                    LEFT JOIN coach_profiles cp ON u.id = cp.user_id 
                                    WHERE u.role = 'coach' AND u.is_approved = 0 AND u.is_active = 1 ORDER BY u.created_at DESC")->fetchAll();
    
    // FAQ with pagination
    $faq_page = isset($_GET['faq_page']) ? max(1, intval($_GET['faq_page'])) : 1;
    $faq_per_page = 10;
    $faq_offset = ($faq_page - 1) * $faq_per_page;
    $faq_total = $pdo->query("SELECT COUNT(*) FROM faqs")->fetchColumn();
    $faq_total_pages = ceil($faq_total / $faq_per_page);
    $faqs = $pdo->query("SELECT * FROM faqs ORDER BY is_pinned DESC, sort_order, id LIMIT $faq_per_page OFFSET $faq_offset")->fetchAll();
    
    // 首頁區塊
    $homepage_blocks = $pdo->query("SELECT * FROM homepage_blocks ORDER BY sort_order, id")->fetchAll();
    
    // 如何認識我們
    $referral_sources = $pdo->query("SELECT * FROM referral_sources ORDER BY sort_order, id")->fetchAll();
    
    // 公告類型
    $announcement_types = $pdo->query("SELECT * FROM announcement_types ORDER BY sort_order, id")->fetchAll();
    
    // 所有 site_settings（供首頁編輯用）
    $all_settings = [];
    $rows = $pdo->query("SELECT setting_key, setting_value, setting_name FROM site_settings")->fetchAll();
    foreach ($rows as $r) { $all_settings[$r['setting_key']] = $r['setting_value']; }
} catch (Exception $e) { $error = $e->getMessage(); }
function ss($key, $default = '') { global $all_settings; return $all_settings[$key] ?? $default; }

$regions = $REGIONS;
$coach_levels = $COACH_LEVELS;

require_once '../includes/admin_header.php';
?>

<div class="max-w-5xl mx-auto" x-data="{ editUser: null, showUserModal: false }">
    <!-- Header -->
    <div class="mb-8">
        <h1 class="text-3xl font-black text-white flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-tr from-accent to-emerald-600 flex items-center justify-center shadow-lg shadow-accent/30">
                <i class="fas fa-cogs text-2xl text-white"></i>
            </div>
            <?php echo htmlspecialchars($page_title); ?>
        </h1>
    </div>

    <!-- Feedback -->
    <?php if ($message): ?>
        <div class="mb-6 p-4 rounded-xl bg-green-500/10 border border-green-500/20 text-green-400 flex items-center gap-3 animate-fade-in-down">
            <i class="fas fa-check-circle text-xl"></i> <span class="font-bold"><?php echo htmlspecialchars($message); ?></span>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="mb-6 p-4 rounded-xl bg-red-500/10 border border-red-500/20 text-red-400 flex items-center gap-3">
            <i class="fas fa-exclamation-circle text-xl"></i> <span class="font-bold"><?php echo htmlspecialchars($error); ?></span>
        </div>
    <?php endif; ?>

    <?php if ($tab === 'bank'): ?>
    <div class="space-y-8">
        <form method="POST" class="max-w-2xl space-y-6">
            <input type="hidden" name="update_settings" value="1">
            
            <!-- 匯款資訊 -->
            <div class="glass-card p-8 hover:border-accent/30 transition-colors">
                <h3 class="text-xl font-bold text-white mb-6 flex items-center gap-3 pb-4 border-b border-white/5">
                    <i class="fas fa-university text-accent"></i> 匯款資訊
                </h3>
                <div>
                    <label class="block text-sm font-bold text-slate-400 mb-2 uppercase tracking-wide">銀行帳號與說明 (支援 HTML)</label>
                    <textarea name="settings[bank_info]" rows="8" class="bg-slate-900/50 border-slate-700 focus:border-accent font-mono text-sm leading-relaxed"><?php echo htmlspecialchars($settings['bank_info'] ?? ''); ?></textarea>
                    <p class="text-xs text-slate-500 mt-2">* 此資訊將顯示於學員儲值頁面</p>
                </div>
            </div>
            
            <!-- Ragic 設定 -->
            <div class="glass-card p-8 hover:border-teal-500/30 transition-colors">
                <h3 class="text-xl font-bold text-white mb-6 flex items-center gap-3 pb-4 border-b border-white/5">
                    <i class="fas fa-calendar-check text-teal-400"></i> Ragic 預約系統
                </h3>
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-bold text-slate-400 mb-2 uppercase tracking-wide">Ragic 報表 URL</label>
                        <input type="url" name="settings[ragic_url]" value="<?php echo htmlspecialchars($settings['ragic_url'] ?? ''); ?>" 
                               class="bg-slate-900/50 border-slate-700 focus:border-teal-500 font-mono text-sm"
                               placeholder="https://ap13.ragic.com/...">
                        <p class="text-xs text-slate-500 mt-2">* 用於外部連結開啟 Ragic 預約系統</p>
                    </div>
                    <div>
                        <label class="block text-sm font-bold text-slate-400 mb-2 uppercase tracking-wide">Ragic 嵌入表單 URL</label>
                        <input type="url" name="settings[ragic_embed_url]" value="<?php echo htmlspecialchars($settings['ragic_embed_url'] ?? ''); ?>" 
                               class="bg-slate-900/50 border-slate-700 focus:border-teal-500 font-mono text-sm"
                               placeholder="https://ap13.ragic.com/...">
                        <p class="text-xs text-slate-500 mt-2">* 用於公開預約狀態頁面的嵌入顯示</p>
                    </div>
                </div>
            </div>
            
            <div class="flex justify-end">
                <button type="submit" class="btn btn-primary px-8 py-3">
                    <i class="fas fa-save mr-2"></i> 儲存設定
                </button>
            </div>
        </form>
    </div>

    <?php endif; ?>

    <?php if ($tab === 'packages'): ?>
    <div class="space-y-8">
        <!-- New Package Form -->
        <div class="glass-card p-8 border-l-4 border-l-accent">
            <h3 class="text-lg font-bold text-white mb-6">新增課程方案</h3>
            <form method="POST" class="grid md:grid-cols-3 gap-6 items-end">
                <input type="hidden" name="action" value="manage_package">
                <div class="md:col-span-2">
                    <label class="block text-xs text-slate-400 mb-1 uppercase font-bold">方案名稱</label>
                    <input type="text" name="name" required placeholder="例如：體驗課 (單堂)" class="h-12 bg-slate-900">
                </div>
                <div>
                    <label class="block text-xs text-slate-400 mb-1 uppercase font-bold">售價 (NT$)</label>
                    <input type="number" name="price" required placeholder="1500" class="h-12 bg-slate-900 font-mono">
                    <p class="text-xs text-slate-500 mt-1">點數將自動設為相同金額（1:1）</p>
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs text-slate-400 mb-1 uppercase font-bold">方案描述</label>
                    <input type="text" name="description" required placeholder="簡短描述..." class="h-12 bg-slate-900">
                </div>
                <div>
                    <button type="submit" class="btn btn-primary w-full h-12">確認新增</button>
                </div>
            </form>
        </div>

        <!-- List -->
        <div class="grid md:grid-cols-3 gap-6">
            <?php foreach ($packages as $p): ?>
            <div class="bg-slate-800/40 rounded-2xl p-6 border border-white/5 relative group hover:bg-slate-800/80 transition-all">
                <div class="absolute top-4 right-4">
                    <form method="POST" onsubmit="return confirm('確定下架？');">
                        <input type="hidden" name="action" value="manage_package">
                        <input type="hidden" name="delete_id" value="<?php echo $p['id']; ?>">
                        <button type="submit" class="text-slate-600 hover:text-red-400 transition-colors"><i class="fas fa-trash-alt"></i></button>
                    </form>
                </div>
                <div class="text-accent text-xs font-bold uppercase tracking-wider mb-2"><?php echo $p['credit_amount']; ?> POINTS</div>
                <h4 class="text-xl font-bold text-white mb-1"><?php echo htmlspecialchars($p['name']); ?></h4>
                <div class="text-3xl font-black text-white mb-4">$<?php echo number_format($p['price']); ?></div>
                <p class="text-slate-400 text-sm border-t border-white/5 pt-4 mt-4"><?php echo htmlspecialchars($p['description']); ?></p>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <?php endif; ?>

    <?php if ($tab === 'venues'): ?>
    <div class="space-y-6" x-data="{ editingVenue: null }">
        <div class="grid md:grid-cols-2 gap-8">
            <div class="glass-card p-6">
                <h3 class="text-lg font-bold text-white mb-6">場地列表</h3>
                <div class="space-y-3">
                    <?php foreach ($venues as $v): ?>
                    <div class="p-4 bg-slate-900/50 rounded-xl border border-white/5 hover:border-accent/30 transition-all">
                        <div class="flex items-center justify-between mb-3">
                            <div>
                                <div class="font-bold text-white"><?php echo htmlspecialchars($v['name']); ?></div>
                                <div class="text-xs text-slate-400"><?php echo $regions[$v['region'] ?? 'north'] ?? ''; ?></div>
                            </div>
                            <div class="flex items-center gap-2">
                                <button @click="editingVenue = editingVenue === <?php echo $v['id']; ?> ? null : <?php echo $v['id']; ?>" 
                                        class="w-8 h-8 rounded-lg bg-slate-800 text-slate-400 hover:bg-accent/20 hover:text-accent transition-colors">
                                    <i class="fas fa-clock"></i>
                                </button>
                                <form method="POST" onsubmit="return confirm('確定停用？');" class="inline">
                                    <input type="hidden" name="action" value="manage_venue">
                                    <input type="hidden" name="delete_id" value="<?php echo $v['id']; ?>">
                                    <button class="w-8 h-8 rounded-lg bg-slate-800 text-slate-500 hover:bg-red-500/20 hover:text-red-400 transition-colors"><i class="fas fa-times"></i></button>
                                </form>
                            </div>
                        </div>
                        
                        <!-- 時段費率顯示 -->
                        <div class="grid grid-cols-2 gap-2 text-xs">
                            <div class="bg-amber-500/10 rounded-lg p-2">
                                <div class="text-amber-400 font-bold mb-1"><i class="fas fa-sun mr-1"></i>日間 <?php echo date('H:i', strtotime($v['day_start'] ?? '06:00')); ?>-<?php echo date('H:i', strtotime($v['day_end'] ?? '18:00')); ?></div>
                                <div class="text-slate-300">場地 $<?php echo number_format($v['day_hourly_rate'] ?? 0); ?>/hr</div>
                                <div class="text-slate-400">燈光 $<?php echo number_format($v['day_light_fee'] ?? 0); ?>/hr</div>
                            </div>
                            <div class="bg-indigo-500/10 rounded-lg p-2">
                                <div class="text-indigo-400 font-bold mb-1"><i class="fas fa-moon mr-1"></i>夜間</div>
                                <div class="text-slate-300">場地 $<?php echo number_format($v['night_hourly_rate'] ?? 0); ?>/hr</div>
                                <div class="text-slate-400">燈光 $<?php echo number_format($v['night_light_fee'] ?? 0); ?>/hr</div>
                            </div>
                        </div>
                        
                        <!-- 退費機制摘要 -->
                        <?php 
                        $rv = intval($v['refund_days_venue'] ?? 0);
                        $rl = intval($v['refund_days_light'] ?? 0);
                        $rp = intval($v['refund_days_peak'] ?? 0);
                        if ($rv || $rl || $rp): ?>
                        <div class="mt-2 p-2 rounded-lg bg-amber-500/5 border border-amber-500/10">
                            <div class="text-[10px] text-amber-400 font-bold mb-1"><i class="fas fa-hand-holding-usd mr-1"></i>退費機制</div>
                            <div class="flex flex-wrap gap-x-3 gap-y-0.5 text-[10px] text-slate-400">
                                <?php if ($rv): ?><span>場地費 <?php echo $rv; ?> 天前不退</span><?php endif; ?>
                                <?php if ($rl): ?><span>燈光費 <?php echo $rl; ?> 天前不退</span><?php endif; ?>
                                <?php if ($rp): ?><span>尖峰費 <?php echo $rp; ?> 天前不退</span><?php endif; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <!-- 編輯時段費率表單 -->
                        <div x-show="editingVenue === <?php echo $v['id']; ?>" x-collapse class="mt-4 pt-4 border-t border-white/10">
                            <form method="POST" class="space-y-3">
                                <input type="hidden" name="action" value="update_venue_rates">
                                <input type="hidden" name="venue_id" value="<?php echo $v['id']; ?>">
                                
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="text-xs text-slate-400 block mb-1">日間開始</label>
                                        <select name="day_start" class="w-full text-sm bg-slate-800 border-slate-700 rounded px-2 py-1.5">
                                            <?php
                                            $current_start = substr($v['day_start'] ?? '06:00', 0, 5);
                                            for ($h = 0; $h < 24; $h++) {
                                                for ($m = 0; $m < 60; $m += 30) {
                                                    $time = sprintf('%02d:%02d', $h, $m);
                                                    $selected = ($time === $current_start) ? 'selected' : '';
                                                    echo "<option value=\"$time\" $selected>$time</option>";
                                                }
                                            }
                                            ?>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="text-xs text-slate-400 block mb-1">日間結束</label>
                                        <select name="day_end" class="w-full text-sm bg-slate-800 border-slate-700 rounded px-2 py-1.5">
                                            <?php
                                            $current_end = substr($v['day_end'] ?? '18:00', 0, 5);
                                            for ($h = 0; $h < 24; $h++) {
                                                for ($m = 0; $m < 60; $m += 30) {
                                                    $time = sprintf('%02d:%02d', $h, $m);
                                                    $selected = ($time === $current_end) ? 'selected' : '';
                                                    echo "<option value=\"$time\" $selected>$time</option>";
                                                }
                                            }
                                            ?>
                                        </select>
                                    </div>
                                </div>
                                
                                <div class="bg-amber-500/5 rounded-lg p-3">
                                    <div class="text-xs text-amber-400 font-bold mb-2"><i class="fas fa-sun mr-1"></i>日間費率</div>
                                    <div class="grid grid-cols-2 gap-2">
                                        <div>
                                            <label class="text-xs text-slate-500">場地費/hr</label>
                                            <input type="number" name="day_hourly_rate" value="<?php echo intval($v['day_hourly_rate'] ?? 0); ?>" 
                                                   class="w-full text-sm bg-slate-800 border-slate-700 rounded px-2 py-1.5 font-mono">
                                        </div>
                                        <div>
                                            <label class="text-xs text-slate-500">燈光費/hr</label>
                                            <input type="number" name="day_light_fee" value="<?php echo intval($v['day_light_fee'] ?? 0); ?>" 
                                                   class="w-full text-sm bg-slate-800 border-slate-700 rounded px-2 py-1.5 font-mono">
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="bg-indigo-500/5 rounded-lg p-3">
                                    <div class="text-xs text-indigo-400 font-bold mb-2"><i class="fas fa-moon mr-1"></i>夜間費率</div>
                                    <div class="grid grid-cols-2 gap-2">
                                        <div>
                                            <label class="text-xs text-slate-500">場地費/hr</label>
                                            <input type="number" name="night_hourly_rate" value="<?php echo intval($v['night_hourly_rate'] ?? 0); ?>" 
                                                   class="w-full text-sm bg-slate-800 border-slate-700 rounded px-2 py-1.5 font-mono">
                                        </div>
                                        <div>
                                            <label class="text-xs text-slate-500">燈光費/hr</label>
                                            <input type="number" name="night_light_fee" value="<?php echo intval($v['night_light_fee'] ?? 0); ?>" 
                                                   class="w-full text-sm bg-slate-800 border-slate-700 rounded px-2 py-1.5 font-mono">
                                        </div>
                                    </div>
                                </div>
                                
                                <button type="submit" class="w-full py-2 rounded-lg bg-accent text-white font-bold text-sm hover:bg-accent/80 transition-colors">
                                    <i class="fas fa-save mr-1"></i>儲存費率
                                </button>
                            </form>
                            
                            <!-- 尖峰/離峰時段管理 -->
                            <?php 
                            $peak_periods = $venue_peak_periods[$v['id']] ?? [];
                            if (count($peak_periods) > 0): 
                            ?>
                            <div class="mt-4 pt-4 border-t border-white/10">
                                <div class="flex items-center justify-between mb-3">
                                    <h4 class="text-sm font-bold text-white"><i class="fas fa-chart-line text-accent mr-2"></i>尖峰/離峰時段</h4>
                                    <span class="text-xs text-slate-500"><?php echo count($peak_periods); ?> 個時段</span>
                                </div>
                                <div class="space-y-2">
                                    <?php foreach ($peak_periods as $pp): ?>
                                    <div class="flex items-center justify-between p-2 rounded-lg <?php echo $pp['is_peak'] ? 'bg-red-500/10 border border-red-500/20' : 'bg-blue-500/10 border border-blue-500/20'; ?>">
                                        <div class="flex-1">
                                            <div class="flex items-center gap-2">
                                                <span class="text-xs font-bold <?php echo $pp['is_peak'] ? 'text-red-400' : 'text-blue-400'; ?>">
                                                    <?php echo $pp['is_peak'] ? '🔥 尖峰' : '💤 離峰'; ?>
                                                </span>
                                                <?php if ($pp['period_name']): ?>
                                                <span class="text-xs text-slate-300"><?php echo htmlspecialchars($pp['period_name']); ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="text-xs text-slate-400 mt-1">
                                                <i class="fas fa-clock mr-1"></i><?php echo substr($pp['start_time'], 0, 5); ?> - <?php echo substr($pp['end_time'], 0, 5); ?>
                                                <?php if ($pp['is_peak'] && floatval($pp['peak_surcharge']) > 0): ?>
                                                <span class="mx-2">|</span>
                                                尖峰使用費 +$<?php echo number_format($pp['peak_surcharge']); ?>/hr
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <form method="POST" class="inline" onsubmit="return confirm('確定刪除此時段？');">
                                            <input type="hidden" name="action" value="manage_peak_period">
                                            <input type="hidden" name="venue_id" value="<?php echo $v['id']; ?>">
                                            <input type="hidden" name="delete_period_id" value="<?php echo $pp['id']; ?>">
                                            <button type="submit" class="w-6 h-6 rounded bg-slate-800 text-slate-500 hover:bg-red-500/20 hover:text-red-400 transition-colors text-xs">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                        </form>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <!-- 退費機制設定 -->
                            <div class="mt-4 pt-4 border-t border-white/10">
                                <h4 class="text-sm font-bold text-white mb-3"><i class="fas fa-hand-holding-usd text-amber-400 mr-2"></i>退費機制</h4>
                                <p class="text-[10px] text-slate-500 mb-3">設定學員或教練在上課前幾天內退課時，以下費用將不予退還。設為 0 表示隨時可全額退費。</p>
                                <form method="POST" class="space-y-3">
                                    <input type="hidden" name="action" value="update_venue_refund">
                                    <input type="hidden" name="venue_id" value="<?php echo $v['id']; ?>">
                                    <div class="grid grid-cols-3 gap-2">
                                        <div>
                                            <label class="text-[11px] text-slate-400 block mb-1"><i class="fas fa-building text-slate-500 mr-1"></i>場地費</label>
                                            <div class="flex items-center gap-1">
                                                <input type="number" name="refund_days_venue" min="0" value="<?php echo intval($v['refund_days_venue'] ?? 0); ?>" class="w-full text-sm bg-slate-800 border-slate-700 rounded px-2 py-1.5 font-mono">
                                                <span class="text-[10px] text-slate-500 whitespace-nowrap">天前</span>
                                            </div>
                                        </div>
                                        <div>
                                            <label class="text-[11px] text-slate-400 block mb-1"><i class="fas fa-lightbulb text-amber-500/50 mr-1"></i>燈光費</label>
                                            <div class="flex items-center gap-1">
                                                <input type="number" name="refund_days_light" min="0" value="<?php echo intval($v['refund_days_light'] ?? 0); ?>" class="w-full text-sm bg-slate-800 border-slate-700 rounded px-2 py-1.5 font-mono">
                                                <span class="text-[10px] text-slate-500 whitespace-nowrap">天前</span>
                                            </div>
                                        </div>
                                        <div>
                                            <label class="text-[11px] text-slate-400 block mb-1"><i class="fas fa-fire text-red-500/50 mr-1"></i>尖峰費</label>
                                            <div class="flex items-center gap-1">
                                                <input type="number" name="refund_days_peak" min="0" value="<?php echo intval($v['refund_days_peak'] ?? 0); ?>" class="w-full text-sm bg-slate-800 border-slate-700 rounded px-2 py-1.5 font-mono">
                                                <span class="text-[10px] text-slate-500 whitespace-nowrap">天前</span>
                                            </div>
                                        </div>
                                    </div>
                                    <button type="submit" class="w-full py-2 rounded-lg bg-amber-500/20 text-amber-400 font-bold text-sm hover:bg-amber-500/30 transition-colors">
                                        <i class="fas fa-save mr-1"></i>儲存退費機制
                                    </button>
                                </form>
                            </div>
                            
                            <!-- 新增尖峰/離峰時段表單 -->
                            <div class="mt-4 pt-4 border-t border-white/10">
                                <h4 class="text-sm font-bold text-white mb-3"><i class="fas fa-plus-circle text-accent mr-2"></i>新增時段</h4>
                                <form method="POST" class="space-y-3">
                                    <input type="hidden" name="action" value="manage_peak_period">
                                    <input type="hidden" name="venue_id" value="<?php echo $v['id']; ?>">
                                    
                                    <div class="grid grid-cols-2 gap-2">
                                        <div>
                                            <label class="text-xs text-slate-400 block mb-1">時段類型</label>
                                            <select name="is_peak" class="w-full text-sm bg-slate-800 border-slate-700 rounded px-2 py-1.5">
                                                <option value="1">🔥 尖峰時段</option>
                                                <option value="0">💤 離峰時段</option>
                                            </select>
                                        </div>
                                        <div>
                                            <label class="text-xs text-slate-400 block mb-1">時段名稱（選填）</label>
                                            <input type="text" name="period_name" placeholder="如：早晨尖峰" class="w-full text-sm bg-slate-800 border-slate-700 rounded px-2 py-1.5">
                                        </div>
                                    </div>
                                    
                                    <div class="grid grid-cols-2 gap-2">
                                        <div>
                                            <label class="text-xs text-slate-400 block mb-1">開始時間</label>
                                            <select name="start_time" required class="w-full text-sm bg-slate-800 border-slate-700 rounded px-2 py-1.5">
                                                <?php
                                                for ($h = 0; $h < 24; $h++) {
                                                    for ($m = 0; $m < 60; $m += 30) {
                                                        $time = sprintf('%02d:%02d', $h, $m);
                                                        echo "<option value=\"$time\">$time</option>";
                                                    }
                                                }
                                                ?>
                                            </select>
                                        </div>
                                        <div>
                                            <label class="text-xs text-slate-400 block mb-1">結束時間</label>
                                            <select name="end_time" required class="w-full text-sm bg-slate-800 border-slate-700 rounded px-2 py-1.5">
                                                <?php
                                                for ($h = 0; $h < 24; $h++) {
                                                    for ($m = 0; $m < 60; $m += 30) {
                                                        $time = sprintf('%02d:%02d', $h, $m);
                                                        echo "<option value=\"$time\">$time</option>";
                                                    }
                                                }
                                                ?>
                                            </select>
                                        </div>
                                    </div>
                                    
                                    <div>
                                        <label class="text-xs text-slate-400 block mb-1">尖峰使用費/hr（額外加收，0 表示不加收）</label>
                                        <input type="number" name="peak_surcharge" placeholder="200" value="0" class="w-full text-sm bg-slate-800 border-slate-700 rounded px-2 py-1.5 font-mono">
                                        <p class="text-[10px] text-slate-600 mt-1">此費用會額外加在基本場地費+燈光費之上</p>
                                    </div>
                                    
                                    <div>
                                        <label class="text-xs text-slate-400 block mb-1">排序（數字越小越前面）</label>
                                        <input type="number" name="sort_order" value="0" class="w-full text-sm bg-slate-800 border-slate-700 rounded px-2 py-1.5 font-mono">
                                    </div>
                                    
                                    <button type="submit" class="w-full py-2 rounded-lg bg-emerald-500 text-white font-bold text-sm hover:bg-emerald-600 transition-colors">
                                        <i class="fas fa-plus mr-1"></i>新增時段
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="bg-slate-800/30 p-6 rounded-2xl border border-white/5 h-fit">
                <h3 class="text-lg font-bold text-white mb-6">新增場地</h3>
                <form method="POST" class="space-y-4">
                    <input type="hidden" name="action" value="manage_venue">
                    <div>
                        <label class="text-xs text-slate-400 block mb-1">區域</label>
                        <select name="region" class="bg-slate-900" required>
                            <option value="north">北部</option>
                            <option value="central">中部</option>
                            <option value="south">南部</option>
                            <option value="east">東部</option>
                        </select>
                    </div>
                    <div><label class="text-xs text-slate-400 block mb-1">場地名稱</label><input type="text" name="name" required class="bg-slate-900" placeholder="例如：台北網球中心"></div>
                    <div><label class="text-xs text-slate-400 block mb-1">地址</label><input type="text" name="address" class="bg-slate-900" placeholder="詳細地址"></div>
                    <div class="grid grid-cols-2 gap-4">
                        <div><label class="text-xs text-slate-400 block mb-1">場地費用 ($/hr)</label><input type="number" name="hourly_rate" required class="bg-slate-900" placeholder="500"></div>
                        <div><label class="text-xs text-slate-400 block mb-1">燈光費用 ($/hr)</label><input type="number" name="light_fee" class="bg-slate-900" placeholder="100" value="0"></div>
                    </div>
                    <div class="bg-amber-500/5 rounded-lg p-3 border border-amber-500/10">
                        <div class="text-xs text-amber-400 font-bold mb-2"><i class="fas fa-lightbulb mr-1"></i>燈光時段設定（可依季節調整）</div>
                        <p class="text-[11px] text-slate-500 mb-2">日間時段不收燈光費；超過日間結束時間後自動切換為夜間費率</p>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="text-[11px] text-slate-500">日間開始</label>
                                <select name="day_start" class="w-full text-sm bg-slate-800 border-slate-700 rounded px-2 py-1.5">
                                    <?php
                                    for ($h = 0; $h < 24; $h++) {
                                        for ($m = 0; $m < 60; $m += 30) {
                                            $time = sprintf('%02d:%02d', $h, $m);
                                            $selected = ($time === '06:00') ? 'selected' : '';
                                            echo "<option value=\"$time\" $selected>$time</option>";
                                        }
                                    }
                                    ?>
                                </select>
                            </div>
                            <div>
                                <label class="text-[11px] text-slate-500">日間結束</label>
                                <select name="day_end" class="w-full text-sm bg-slate-800 border-slate-700 rounded px-2 py-1.5">
                                    <?php
                                    for ($h = 0; $h < 24; $h++) {
                                        for ($m = 0; $m < 60; $m += 30) {
                                            $time = sprintf('%02d:%02d', $h, $m);
                                            $selected = ($time === '18:00') ? 'selected' : '';
                                            echo "<option value=\"$time\" $selected>$time</option>";
                                        }
                                    }
                                    ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary w-full">新增場地</button>
                </form>
            </div>
        </div>
    </div>

    <?php endif; ?>

    <?php if ($tab === 'students'): ?>
    <div class="space-y-6" x-data="{ expandedStudent: null, adjustingCredits: null }">
        <div class="glass-card overflow-hidden p-0">
            <div class="p-4 bg-slate-800/50 border-b border-white/5">
                <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-3">
                    <h3 class="font-bold text-white"><i class="fas fa-users mr-2 text-accent"></i>學員管理 <span class="text-slate-500 font-normal text-sm ml-1">(共 <?php echo $student_total; ?> 位)</span></h3>
                    <form method="GET" class="flex items-center gap-2">
                        <input type="hidden" name="tab" value="students">
                        <div class="relative">
                            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-500 text-xs"></i>
                            <input type="text" name="sq" value="<?php echo htmlspecialchars($sq); ?>" 
                                   placeholder="搜尋姓名、帳號、Email、電話..."
                                   class="pl-9 pr-3 py-2 rounded-lg bg-slate-900/50 border border-white/10 text-white text-sm w-64 focus:border-accent/50 focus:outline-none">
                        </div>
                        <button type="submit" class="px-4 py-2 rounded-lg bg-accent/20 text-accent text-sm font-bold hover:bg-accent/30 transition-colors"><i class="fas fa-search mr-1"></i>查詢</button>
                        <?php if ($sq !== ''): ?>
                        <a href="?tab=students" class="px-3 py-2 rounded-lg bg-slate-700 text-slate-400 text-sm hover:text-white transition-colors"><i class="fas fa-times"></i></a>
                        <?php endif; ?>
                    </form>
                </div>
                <?php if ($sq !== ''): ?>
                <div class="mt-2 text-xs text-slate-400"><i class="fas fa-filter mr-1 text-amber-500"></i>搜尋「<span class="text-white"><?php echo htmlspecialchars($sq); ?></span>」— 找到 <?php echo $student_total; ?> 筆結果</div>
                <?php endif; ?>
            </div>
            <div class="divide-y divide-white/5">
                <?php foreach ($students as $s): 
                    $age = null;
                    if (!empty($s['birthday'])) { $bday = new DateTime($s['birthday']); $age = $bday->diff(new DateTime())->y; }
                ?>
                <div class="hover:bg-white/5 transition-colors">
                    <div class="p-4 flex items-center gap-4 cursor-pointer" @click="expandedStudent = expandedStudent === <?php echo $s['id']; ?> ? null : <?php echo $s['id']; ?>">
                        <?php if ($s['avatar']): ?>
                            <img src="/assets/images/<?php echo htmlspecialchars($s['avatar']); ?>" class="w-10 h-10 rounded-full object-cover flex-shrink-0">
                        <?php else: ?>
                            <div class="w-10 h-10 rounded-full bg-slate-700 flex items-center justify-center text-slate-500 text-xs flex-shrink-0"><i class="fas fa-user"></i></div>
                        <?php endif; ?>
                        <div class="flex-1 min-w-0">
                            <div class="flex items-center gap-2">
                                <span class="font-bold text-white"><?php echo htmlspecialchars($s['nickname'] ?: $s['name']); ?></span>
                                <?php if ($s['nickname'] && $s['name'] && $s['nickname'] !== $s['name']): ?>
                                    <span class="text-slate-500 text-xs">(<?php echo htmlspecialchars($s['name']); ?>)</span>
                                <?php endif; ?>
                                <span class="text-slate-600 text-xs"><?php echo htmlspecialchars($s['username']); ?></span>
                            </div>
                            <div class="flex items-center gap-3 text-xs text-slate-400 mt-0.5">
                                <?php if ($s['email']): ?><span><i class="fas fa-envelope text-slate-600 mr-1"></i><?php echo htmlspecialchars($s['email']); ?></span><?php endif; ?>
                                <?php if ($s['phone']): ?><span><i class="fas fa-phone text-slate-600 mr-1"></i><?php echo htmlspecialchars($s['phone']); ?></span><?php endif; ?>
                            </div>
                        </div>
                        <div class="flex items-center gap-4 flex-shrink-0">
                            <?php if ($s['is_active'] == 0): ?>
                            <span class="px-2 py-1 rounded-lg bg-red-500/20 text-red-400 text-xs font-bold">
                                <i class="fas fa-ban mr-1"></i>已停權
                            </span>
                            <?php endif; ?>
                            <div class="text-center">
                                <div class="font-mono font-bold text-accent"><?php echo $s['credits']; ?></div>
                                <div class="text-[10px] text-slate-500">點數</div>
                            </div>
                            <div class="text-center">
                                <div class="font-bold text-emerald-400"><?php echo $s['completed_count'] ?? 0; ?></div>
                                <div class="text-[10px] text-slate-500">完成</div>
                            </div>
                            <a href="export.php?type=student&id=<?php echo $s['id']; ?>" 
                               class="px-3 py-1.5 rounded-lg bg-green-500/10 hover:bg-green-500/20 border border-green-500/20 text-green-400 text-xs font-bold transition-all"
                               title="匯出此學生的課程記錄">
                                <i class="fas fa-file-excel"></i>
                            </a>
                            <a href="export.php?type=single_student_transactions&id=<?php echo $s['id']; ?>" 
                               class="px-3 py-1.5 rounded-lg bg-purple-500/10 hover:bg-purple-500/20 border border-purple-500/20 text-purple-400 text-xs font-bold transition-all"
                               title="匯出此學生的交易紀錄與餘額">
                                <i class="fas fa-receipt"></i>
                            </a>
                            <div class="text-center">
                                <div class="font-bold text-slate-300"><?php echo $s['total_bookings'] ?? 0; ?></div>
                                <div class="text-[10px] text-slate-500">總課</div>
                            </div>
                            <div class="text-center">
                                <div class="font-bold <?php echo ($s['pending_count'] ?? 0) > 0 ? 'text-amber-400' : 'text-slate-600'; ?>"><?php echo $s['pending_count'] ?? 0; ?></div>
                                <div class="text-[10px] text-slate-500">未確認</div>
                            </div>
                            <div class="text-center">
                                <div class="font-bold <?php echo ($s['cancelled_count'] ?? 0) > 0 ? 'text-red-400' : 'text-slate-600'; ?>"><?php echo $s['cancelled_count'] ?? 0; ?></div>
                                <div class="text-[10px] text-slate-500">退課</div>
                            </div>
                            <span class="px-2 py-0.5 rounded text-xs <?php echo !empty($s['tennis_level_custom']) ? 'bg-accent/20 text-accent' : 'bg-slate-700 text-slate-400'; ?>">
                                <?php echo htmlspecialchars($s['tennis_level_custom'] ?? '未設定'); ?>
                            </span>
                            <i class="fas fa-chevron-down text-slate-600 text-xs transition-transform" :class="expandedStudent === <?php echo $s['id']; ?> && 'rotate-180'"></i>
                        </div>
                    </div>
                    <!-- 展開詳情 -->
                    <div x-show="expandedStudent === <?php echo $s['id']; ?>" x-collapse class="px-4 pb-4">
                        <div class="bg-slate-900/50 rounded-xl p-4 grid grid-cols-2 md:grid-cols-4 gap-3 text-xs">
                            <div>
                                <div class="text-slate-500 mb-1">年齡</div>
                                <div class="text-white"><?php echo $age ? $age . ' 歲' : '-'; ?></div>
                            </div>
                            <div>
                                <div class="text-slate-500 mb-1">居住地</div>
                                <div class="text-white"><?php echo htmlspecialchars($s['residence'] ?? '-'); ?></div>
                            </div>
                            <div>
                                <div class="text-slate-500 mb-1">LINE ID</div>
                                <div class="text-white"><?php echo htmlspecialchars($s['line_id'] ?? '-'); ?></div>
                            </div>
                            <div>
                                <div class="text-slate-500 mb-1">認識管道</div>
                                <div class="text-white"><?php echo htmlspecialchars($s['referral_source'] ?? '-'); ?></div>
                            </div>
                            <div>
                                <div class="text-slate-500 mb-1">註冊日期</div>
                                <div class="text-white"><?php echo date('Y/m/d', strtotime($s['created_at'])); ?></div>
                            </div>
                            <div>
                                <div class="text-slate-500 mb-1">學歷</div>
                                <div class="text-white"><?php echo htmlspecialchars($s['highest_education'] ?? '-'); ?></div>
                            </div>
                            <?php if (!empty($s['health_status'])): ?>
                            <div class="col-span-2">
                                <div class="text-slate-500 mb-1">健康狀況</div>
                                <div class="text-white"><?php echo htmlspecialchars($s['health_status']); ?></div>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($s['learning_goals'])): ?>
                            <div class="col-span-2">
                                <div class="text-slate-500 mb-1">學習目標</div>
                                <div class="text-white"><?php echo htmlspecialchars($s['learning_goals']); ?></div>
                            </div>
                            <?php endif; ?>
                        </div>
                        <div class="space-y-3 mt-3">
                            <form method="POST" class="flex gap-1">
                                <input type="hidden" name="action" value="update_note">
                                <input type="hidden" name="user_id" value="<?php echo $s['id']; ?>">
                                <input type="text" name="admin_note" value="<?php echo htmlspecialchars($s['admin_note'] ?? ''); ?>" class="flex-1 text-xs bg-slate-800 border-slate-700 rounded px-3 py-1.5" placeholder="管理員備註...">
                                <button type="submit" class="px-3 py-1.5 rounded bg-slate-700 text-slate-400 hover:text-accent text-xs"><i class="fas fa-save mr-1"></i>儲存</button>
                            </form>
                            
                            <div class="flex items-center gap-2">
                                <button @click="adjustingCredits = adjustingCredits === <?php echo $s['id']; ?> ? null : <?php echo $s['id']; ?>" class="px-3 py-1.5 rounded bg-amber-500/10 text-amber-400 hover:bg-amber-500/20 text-xs">
                                    <i class="fas fa-coins mr-1"></i>調整點數
                                </button>
                                <form method="POST" class="inline" onsubmit="return confirm('確定<?php echo $s['is_active'] ? '停權' : '恢復'; ?>學員「<?php echo addslashes(htmlspecialchars($s['name'])); ?>」？');">
                                    <input type="hidden" name="action" value="toggle_student_status">
                                    <input type="hidden" name="user_id" value="<?php echo $s['id']; ?>">
                                    <input type="hidden" name="current_status" value="<?php echo $s['is_active']; ?>">
                                    <?php if ($s['is_active']): ?>
                                    <button type="submit" class="px-3 py-1.5 rounded bg-red-500/10 text-red-400 hover:bg-red-500/20 text-xs">
                                        <i class="fas fa-ban mr-1"></i>停權
                                    </button>
                                    <?php else: ?>
                                    <button type="submit" class="px-3 py-1.5 rounded bg-emerald-500/10 text-emerald-400 hover:bg-emerald-500/20 text-xs">
                                        <i class="fas fa-check-circle mr-1"></i>恢復
                                    </button>
                                    <?php endif; ?>
                                </form>
                            </div>
                            
                            <!-- 點數調整表單 -->
                            <div x-show="adjustingCredits === <?php echo $s['id']; ?>" x-collapse class="p-3 rounded-lg bg-amber-500/5 border border-amber-500/20">
                                <form method="POST" class="space-y-2">
                                    <input type="hidden" name="action" value="adjust_credits">
                                    <input type="hidden" name="user_id" value="<?php echo $s['id']; ?>">
                                    <div class="text-xs text-amber-400 font-bold mb-2">
                                        <i class="fas fa-coins mr-1"></i>調整點數（目前：<?php echo $s['credits']; ?> 點）
                                    </div>
                                    <div class="grid grid-cols-2 gap-2">
                                        <div>
                                            <label class="text-[10px] text-slate-400 block mb-1">調整金額</label>
                                            <input type="number" name="adjustment" required class="w-full text-xs bg-slate-900 border-slate-700 rounded px-2 py-1.5" placeholder="+100 或 -50">
                                        </div>
                                        <div>
                                            <label class="text-[10px] text-slate-400 block mb-1">調整原因</label>
                                            <input type="text" name="reason" required class="w-full text-xs bg-slate-900 border-slate-700 rounded px-2 py-1.5" placeholder="補償、調整等">
                                        </div>
                                    </div>
                                    <div class="flex gap-2">
                                        <button type="submit" class="px-3 py-1.5 rounded bg-amber-500/20 text-amber-400 hover:bg-amber-500/30 text-xs font-bold">
                                            <i class="fas fa-check mr-1"></i>確認調整
                                        </button>
                                        <button type="button" @click="adjustingCredits = null" class="px-3 py-1.5 rounded bg-slate-700 text-slate-400 hover:bg-slate-600 text-xs">
                                            取消
                                        </button>
                                    </div>
                                </form>
                            </div>

                            <!-- 記錄區塊：儲值/完成/退費/補單 -->
                            <div class="mt-4" x-data="{ recordTab: 'orders' }">
                                <div class="flex gap-1 mb-3 flex-wrap">
                                    <button @click="recordTab = 'orders'" :class="recordTab === 'orders' ? 'bg-blue-500/20 text-blue-400 border-blue-500/30' : 'bg-slate-800 text-slate-400 border-slate-700'" class="px-3 py-1.5 rounded-lg text-xs font-bold border transition-colors">
                                        <i class="fas fa-receipt mr-1"></i>儲值紀錄
                                    </button>
                                    <button @click="recordTab = 'completed'" :class="recordTab === 'completed' ? 'bg-emerald-500/20 text-emerald-400 border-emerald-500/30' : 'bg-slate-800 text-slate-400 border-slate-700'" class="px-3 py-1.5 rounded-lg text-xs font-bold border transition-colors">
                                        <i class="fas fa-check-circle mr-1"></i>完成課程
                                    </button>
                                    <button @click="recordTab = 'cancelled'" :class="recordTab === 'cancelled' ? 'bg-red-500/20 text-red-400 border-red-500/30' : 'bg-slate-800 text-slate-400 border-slate-700'" class="px-3 py-1.5 rounded-lg text-xs font-bold border transition-colors">
                                        <i class="fas fa-times-circle mr-1"></i>取消退費
                                    </button>
                                    <button @click="recordTab = 'manual'" :class="recordTab === 'manual' ? 'bg-purple-500/20 text-purple-400 border-purple-500/30' : 'bg-slate-800 text-slate-400 border-slate-700'" class="px-3 py-1.5 rounded-lg text-xs font-bold border transition-colors">
                                        <i class="fas fa-plus-circle mr-1"></i>補單
                                    </button>
                                </div>

                                <!-- 儲值紀錄 -->
                                <div x-show="recordTab === 'orders'" class="bg-slate-800/30 rounded-xl border border-white/5 overflow-hidden">
                                    <?php $orders = $student_records[$s['id']]['orders'] ?? []; ?>
                                    <?php if (empty($orders)): ?>
                                    <div class="p-6 text-center text-slate-500 text-xs"><i class="fas fa-receipt text-2xl mb-2 block"></i>尚無儲值紀錄</div>
                                    <?php else: ?>
                                    <div class="max-h-64 overflow-y-auto">
                                    <table class="w-full text-xs">
                                        <thead class="bg-slate-800/80 sticky top-0">
                                            <tr>
                                                <th class="px-3 py-2 text-left text-slate-400">日期</th>
                                                <th class="px-3 py-2 text-left text-slate-400">方案</th>
                                                <th class="px-3 py-2 text-right text-slate-400">金額</th>
                                                <th class="px-3 py-2 text-right text-slate-400">點數</th>
                                                <th class="px-3 py-2 text-center text-slate-400">狀態</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-white/5">
                                            <?php foreach ($orders as $ord): ?>
                                            <tr class="hover:bg-white/5">
                                                <td class="px-3 py-2 text-slate-300"><?php echo date('Y/m/d H:i', strtotime($ord['created_at'])); ?></td>
                                                <td class="px-3 py-2 text-white"><?php echo htmlspecialchars($ord['package_name'] ?? '未知方案'); ?></td>
                                                <td class="px-3 py-2 text-right text-slate-300">$<?php echo number_format($ord['amount']); ?></td>
                                                <td class="px-3 py-2 text-right text-accent font-bold"><?php echo number_format($ord['credit_amount'] ?? 0); ?></td>
                                                <td class="px-3 py-2 text-center">
                                                    <?php
                                                    $status_map = ['pending' => ['待付款', 'text-amber-400 bg-amber-500/10'], 'paid' => ['已付款', 'text-blue-400 bg-blue-500/10'], 'verified' => ['已確認', 'text-emerald-400 bg-emerald-500/10'], 'cancelled' => ['已取消', 'text-red-400 bg-red-500/10']];
                                                    $st = $status_map[$ord['payment_status']] ?? ['未知', 'text-slate-400 bg-slate-500/10'];
                                                    ?>
                                                    <span class="px-2 py-0.5 rounded <?php echo $st[1]; ?>"><?php echo $st[0]; ?></span>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                    </div>
                                    <?php endif; ?>
                                </div>

                                <!-- 完成課程紀錄 -->
                                <div x-show="recordTab === 'completed'" class="bg-slate-800/30 rounded-xl border border-white/5 overflow-hidden">
                                    <?php $completed = $student_records[$s['id']]['completed'] ?? []; ?>
                                    <?php if (empty($completed)): ?>
                                    <div class="p-6 text-center text-slate-500 text-xs"><i class="fas fa-check-circle text-2xl mb-2 block"></i>尚無完成課程紀錄</div>
                                    <?php else: ?>
                                    <div class="max-h-64 overflow-y-auto">
                                    <table class="w-full text-xs">
                                        <thead class="bg-slate-800/80 sticky top-0">
                                            <tr>
                                                <th class="px-3 py-2 text-left text-slate-400">日期</th>
                                                <th class="px-3 py-2 text-left text-slate-400">時間</th>
                                                <th class="px-3 py-2 text-left text-slate-400">教練</th>
                                                <th class="px-3 py-2 text-left text-slate-400">場地</th>
                                                <th class="px-3 py-2 text-right text-slate-400">時長</th>
                                                <th class="px-3 py-2 text-right text-slate-400">扣除點數</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-white/5">
                                            <?php foreach ($completed as $cb): 
                                                $weekdays = ['日','一','二','三','四','五','六'];
                                            ?>
                                            <tr class="hover:bg-white/5">
                                                <td class="px-3 py-2 text-slate-300"><?php echo date('m/d', strtotime($cb['start_time'])); ?> (<?php echo $weekdays[date('w', strtotime($cb['start_time']))]; ?>)</td>
                                                <td class="px-3 py-2 text-white"><?php echo date('H:i', strtotime($cb['start_time'])); ?>-<?php echo date('H:i', strtotime($cb['end_time'])); ?></td>
                                                <td class="px-3 py-2 text-slate-300"><?php echo htmlspecialchars($cb['coach_nickname'] ?: $cb['coach_name']); ?></td>
                                                <td class="px-3 py-2 text-slate-300"><?php echo htmlspecialchars($cb['venue_name']); ?></td>
                                                <td class="px-3 py-2 text-right text-slate-300"><?php echo $cb['duration_hours']; ?>h</td>
                                                <td class="px-3 py-2 text-right text-accent font-bold"><?php echo $cb['credits_deducted'] ? number_format($cb['credits_deducted']) : '-'; ?></td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                    </div>
                                    <?php endif; ?>
                                </div>

                                <!-- 取消退費紀錄 -->
                                <div x-show="recordTab === 'cancelled'" class="bg-slate-800/30 rounded-xl border border-white/5 overflow-hidden">
                                    <?php $cancelled = $student_records[$s['id']]['cancelled'] ?? []; ?>
                                    <?php if (empty($cancelled)): ?>
                                    <div class="p-6 text-center text-slate-500 text-xs"><i class="fas fa-times-circle text-2xl mb-2 block"></i>尚無取消退費紀錄</div>
                                    <?php else: ?>
                                    <div class="max-h-64 overflow-y-auto">
                                    <table class="w-full text-xs">
                                        <thead class="bg-slate-800/80 sticky top-0">
                                            <tr>
                                                <th class="px-3 py-2 text-left text-slate-400">課程日期</th>
                                                <th class="px-3 py-2 text-left text-slate-400">教練</th>
                                                <th class="px-3 py-2 text-left text-slate-400">場地</th>
                                                <th class="px-3 py-2 text-center text-slate-400">狀態</th>
                                                <th class="px-3 py-2 text-left text-slate-400">取消方/原因</th>
                                                <th class="px-3 py-2 text-right text-slate-400">退還點數</th>
                                                <th class="px-3 py-2 text-left text-slate-400">取消時間</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-white/5">
                                            <?php foreach ($cancelled as $cb): 
                                                $cancel_by_map = ['student' => '學員', 'coach' => '教練', 'admin' => '管理員'];
                                            ?>
                                            <tr class="hover:bg-white/5">
                                                <td class="px-3 py-2 text-slate-300"><?php echo date('m/d H:i', strtotime($cb['start_time'])); ?></td>
                                                <td class="px-3 py-2 text-slate-300"><?php echo htmlspecialchars($cb['coach_nickname'] ?: $cb['coach_name']); ?></td>
                                                <td class="px-3 py-2 text-slate-300"><?php echo htmlspecialchars($cb['venue_name']); ?></td>
                                                <td class="px-3 py-2 text-center">
                                                    <span class="px-2 py-0.5 rounded <?php echo $cb['status'] === 'cancelled' ? 'bg-amber-500/10 text-amber-400' : 'bg-red-500/10 text-red-400'; ?>">
                                                        <?php echo $cb['status'] === 'cancelled' ? '取消' : '拒絕'; ?>
                                                    </span>
                                                </td>
                                                <td class="px-3 py-2 text-slate-400">
                                                    <span class="text-slate-500"><?php echo $cancel_by_map[$cb['cancelled_by'] ?? ''] ?? '-'; ?></span>
                                                    <?php if ($cb['cancel_reason']): ?>
                                                    <span class="ml-1" title="<?php echo htmlspecialchars($cb['cancel_reason']); ?>">
                                                        <?php echo mb_substr(htmlspecialchars($cb['cancel_reason']), 0, 15); echo mb_strlen($cb['cancel_reason']) > 15 ? '...' : ''; ?>
                                                    </span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="px-3 py-2 text-right text-amber-400 font-bold"><?php echo $cb['credits_deducted'] ? number_format($cb['credits_deducted']) : '-'; ?></td>
                                                <td class="px-3 py-2 text-slate-500"><?php echo $cb['cancelled_at'] ? date('m/d H:i', strtotime($cb['cancelled_at'])) : '-'; ?></td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                    </div>
                                    <?php endif; ?>
                                </div>

                                <!-- 補單 -->
                                <div x-show="recordTab === 'manual'" class="bg-purple-500/5 rounded-xl border border-purple-500/20 p-4">
                                    <div class="text-xs text-purple-400 font-bold mb-3">
                                        <i class="fas fa-plus-circle mr-1"></i>補單 — 為臨時上課或未及時建立的課程補建紀錄
                                    </div>
                                    <form method="POST" class="space-y-3" onsubmit="return confirm('確定要為此學員補建課程紀錄嗎？');">
                                        <input type="hidden" name="action" value="manual_booking">
                                        <input type="hidden" name="_redirect_tab" value="students">
                                        <input type="hidden" name="manual_student_id" value="<?php echo $s['id']; ?>">
                                        <div class="grid grid-cols-2 md:grid-cols-4 gap-2">
                                            <div>
                                                <label class="text-[10px] text-slate-400 block mb-1">教練 <span class="text-red-400">*</span></label>
                                                <select name="manual_coach_id" required class="w-full text-xs bg-slate-900 border-slate-700 rounded px-2 py-1.5">
                                                    <option value="">選擇教練</option>
                                                    <?php foreach ($all_coaches as $ac): ?>
                                                    <option value="<?php echo $ac['id']; ?>"><?php echo htmlspecialchars($ac['nickname'] ?: $ac['name']); ?> ($/hr: <?php echo number_format($ac['hourly_rate']); ?>)</option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div>
                                                <label class="text-[10px] text-slate-400 block mb-1">場地 <span class="text-red-400">*</span></label>
                                                <select name="manual_venue_id" required class="w-full text-xs bg-slate-900 border-slate-700 rounded px-2 py-1.5">
                                                    <option value="">選擇場地</option>
                                                    <?php foreach ($all_venues as $av): ?>
                                                    <option value="<?php echo $av['id']; ?>"><?php echo htmlspecialchars($av['name']); ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div>
                                                <label class="text-[10px] text-slate-400 block mb-1">日期 <span class="text-red-400">*</span></label>
                                                <input type="date" name="manual_date" required class="w-full text-xs bg-slate-900 border-slate-700 rounded px-2 py-1.5">
                                            </div>
                                            <div class="grid grid-cols-2 gap-1">
                                                <div>
                                                    <label class="text-[10px] text-slate-400 block mb-1">開始 <span class="text-red-400">*</span></label>
                                                    <select name="manual_start_time" required class="w-full text-xs bg-slate-900 border-slate-700 rounded px-2 py-1.5">
                                                        <?php for ($h = 6; $h < 22; $h++): for ($m = 0; $m < 60; $m += 30): $t = sprintf('%02d:%02d', $h, $m); ?>
                                                        <option value="<?php echo $t; ?>"><?php echo $t; ?></option>
                                                        <?php endfor; endfor; ?>
                                                    </select>
                                                </div>
                                                <div>
                                                    <label class="text-[10px] text-slate-400 block mb-1">結束 <span class="text-red-400">*</span></label>
                                                    <select name="manual_end_time" required class="w-full text-xs bg-slate-900 border-slate-700 rounded px-2 py-1.5">
                                                        <?php for ($h = 6; $h < 22; $h++): for ($m = 0; $m < 60; $m += 30): $t = sprintf('%02d:%02d', $h, $m); ?>
                                                        <option value="<?php echo $t; ?>"><?php echo $t; ?></option>
                                                        <?php endfor; endfor; ?>
                                                    </select>
                                                </div>
                                            </div>
                                        </div>
                                        <div>
                                            <label class="text-[10px] text-slate-400 block mb-1">備註</label>
                                            <input type="text" name="manual_note" class="w-full text-xs bg-slate-900 border-slate-700 rounded px-2 py-1.5" placeholder="臨時加課、補課等">
                                        </div>
                                        <div class="p-2 bg-blue-500/10 border border-blue-500/20 rounded text-[10px] text-blue-300">
                                            <i class="fas fa-info-circle mr-1"></i>
                                            <b>費用自動計算：</b>教練費（時薪 × 時長）＋ 場地費 ＋ 燈光費 ＋ 尖峰使用費（如適用），會依所選教練、場地、時段自動計算並拆分存檔。
                                        </div>
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <label class="flex items-center gap-1 text-[10px] text-slate-300 cursor-pointer">
                                                <input type="checkbox" name="manual_skip_signin" value="1" class="rounded">
                                                <span>直接標記完成（不經學員簽到）</span>
                                            </label>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <button type="submit" class="px-4 py-1.5 rounded-lg bg-purple-500/20 text-purple-400 hover:bg-purple-500/30 text-xs font-bold transition-colors">
                                                <i class="fas fa-plus mr-1"></i>建立補單
                                            </button>
                                            <span class="text-[10px] text-slate-500">※ 預設為「待學員簽到」，24 小時未簽到自動完成</span>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php if (empty($students)): ?>
                <div class="p-12 text-center text-slate-500">
                    <i class="fas fa-users text-4xl mb-3"></i>
                    <p><?php echo $sq !== '' ? '沒有符合條件的學員' : '目前沒有學員'; ?></p>
                </div>
                <?php endif; ?>
            </div>
            <?php if ($student_pages > 1): ?>
            <div class="p-4 border-t border-white/5 flex items-center justify-between">
                <div class="text-xs text-slate-500">第 <?php echo $sp; ?> / <?php echo $student_pages; ?> 頁，共 <?php echo $student_total; ?> 筆</div>
                <div class="flex items-center gap-1">
                    <?php
                    $sq_param = $sq !== '' ? '&sq=' . urlencode($sq) : '';
                    if ($sp > 1): ?>
                    <a href="?tab=students&sp=1<?php echo $sq_param; ?>" class="w-8 h-8 rounded-lg bg-slate-700 hover:bg-slate-600 text-slate-400 hover:text-white flex items-center justify-center text-xs transition-colors"><i class="fas fa-angle-double-left"></i></a>
                    <a href="?tab=students&sp=<?php echo $sp - 1; ?><?php echo $sq_param; ?>" class="w-8 h-8 rounded-lg bg-slate-700 hover:bg-slate-600 text-slate-400 hover:text-white flex items-center justify-center text-xs transition-colors"><i class="fas fa-angle-left"></i></a>
                    <?php endif;
                    $start_p = max(1, $sp - 2);
                    $end_p = min($student_pages, $sp + 2);
                    for ($p = $start_p; $p <= $end_p; $p++): ?>
                    <a href="?tab=students&sp=<?php echo $p; ?><?php echo $sq_param; ?>" class="w-8 h-8 rounded-lg flex items-center justify-center text-xs font-bold transition-colors <?php echo $p === $sp ? 'bg-accent text-white' : 'bg-slate-700 hover:bg-slate-600 text-slate-400 hover:text-white'; ?>"><?php echo $p; ?></a>
                    <?php endfor;
                    if ($sp < $student_pages): ?>
                    <a href="?tab=students&sp=<?php echo $sp + 1; ?><?php echo $sq_param; ?>" class="w-8 h-8 rounded-lg bg-slate-700 hover:bg-slate-600 text-slate-400 hover:text-white flex items-center justify-center text-xs transition-colors"><i class="fas fa-angle-right"></i></a>
                    <a href="?tab=students&sp=<?php echo $student_pages; ?><?php echo $sq_param; ?>" class="w-8 h-8 rounded-lg bg-slate-700 hover:bg-slate-600 text-slate-400 hover:text-white flex items-center justify-center text-xs transition-colors"><i class="fas fa-angle-double-right"></i></a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php endif; ?>

    <?php if ($tab === 'coaches'): ?>
    <div class="space-y-6">
        <?php if (!empty($pending_coaches)): ?>
        <div class="glass-card p-6 border-l-4 border-l-amber-500">
            <div class="flex items-start gap-3 mb-5">
                <div class="w-12 h-12 rounded-xl bg-amber-500/20 flex items-center justify-center text-amber-400 flex-shrink-0"><i class="fas fa-user-clock text-xl"></i></div>
                <div>
                    <h3 class="text-lg font-bold text-white flex items-center gap-2">
                        有新的教練申請等待您審核
                        <span class="px-2.5 py-0.5 rounded-full bg-amber-500/20 text-amber-400 text-xs font-bold"><?php echo count($pending_coaches); ?> 位</span>
                    </h3>
                    <p class="text-slate-400 text-sm mt-1">以下教練透過網站註冊申請加入，請確認資料後選擇「批准」或「拒絕」。批准時需要設定教練等級與每小時費用。</p>
                </div>
            </div>
            <div class="space-y-4">
                <?php foreach ($pending_coaches as $pc): ?>
                <div class="bg-slate-900/50 rounded-xl p-5 border border-amber-500/10">
                    <div class="flex flex-col md:flex-row md:items-start justify-between gap-5">
                        <div class="flex-1">
                            <div class="flex items-center gap-3 mb-3">
                                <div class="w-12 h-12 rounded-full bg-amber-500/20 flex items-center justify-center text-amber-400"><i class="fas fa-user-tie text-xl"></i></div>
                                <div>
                                    <div class="text-white font-bold text-lg"><?php echo htmlspecialchars($pc['name']); ?></div>
                                    <div class="text-slate-400 text-xs flex items-center gap-2 flex-wrap">
                                        <?php if ($pc['email']): ?><span><i class="fas fa-envelope mr-1 text-slate-600"></i><?php echo htmlspecialchars($pc['email']); ?></span><?php endif; ?>
                                        <?php if ($pc['phone']): ?><span><i class="fas fa-phone mr-1 text-slate-600"></i><?php echo htmlspecialchars($pc['phone']); ?></span><?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mt-3">
                                <div class="bg-slate-800 rounded-lg p-2.5 text-xs">
                                    <div class="text-slate-500 mb-0.5">教學專長</div>
                                    <div class="text-white font-bold"><?php echo htmlspecialchars($pc['specialty'] ?? '未填寫'); ?></div>
                                </div>
                                <div class="bg-slate-800 rounded-lg p-2.5 text-xs">
                                    <div class="text-slate-500 mb-0.5">教學年資</div>
                                    <div class="text-white font-bold"><?php echo intval($pc['years_experience'] ?? 0); ?> 年</div>
                                </div>
                                <div class="bg-slate-800 rounded-lg p-2.5 text-xs">
                                    <div class="text-slate-500 mb-0.5">持有證照</div>
                                    <div class="text-white font-bold"><?php echo htmlspecialchars($pc['certifications'] ?? '未填寫'); ?></div>
                                </div>
                                <div class="bg-slate-800 rounded-lg p-2.5 text-xs">
                                    <div class="text-slate-500 mb-0.5">申請時間</div>
                                    <div class="text-white font-bold"><?php echo date('Y/m/d H:i', strtotime($pc['created_at'])); ?></div>
                                </div>
                            </div>
                            <?php if (!empty($pc['bio'])): ?>
                            <div class="mt-3">
                                <div class="text-slate-500 text-xs mb-1">自我介紹</div>
                                <div class="text-slate-300 text-sm bg-slate-800 rounded-lg p-3"><?php echo nl2br(htmlspecialchars($pc['bio'])); ?></div>
                            </div>
                            <?php endif; ?>
                        </div>
                        <div class="flex flex-col gap-3 min-w-[220px] md:border-l md:border-white/5 md:pl-5">
                            <div class="text-xs text-slate-400 font-bold uppercase tracking-wide mb-1"><i class="fas fa-sliders-h mr-1"></i>審核設定</div>
                            <form method="POST" class="space-y-3">
                                <input type="hidden" name="action" value="approve_coach">
                                <input type="hidden" name="coach_id" value="<?php echo $pc['id']; ?>">
                                <div>
                                    <label class="text-sm text-slate-300 block mb-1 font-medium">指定教練等級</label>
                                    <input type="text" name="coach_level" value="菁英教練" class="w-full text-sm bg-slate-800 border-slate-700 rounded-lg px-3 py-2" placeholder="例如：菁英教練、資深教練">
                                    <p class="text-[11px] text-slate-600 mt-1">可自由輸入教練等級名稱</p>
                                </div>
                                <div>
                                    <label class="text-sm text-slate-300 block mb-1 font-medium">每小時教學費用 (NT$)</label>
                                    <input type="number" name="base_hourly_rate" value="500" class="w-full text-sm bg-slate-800 border-slate-700 rounded-lg px-3 py-2 font-mono">
                                    <p class="text-[11px] text-slate-600 mt-1">此費用用於計算學員預約扣點數</p>
                                </div>
                                <button type="submit" class="w-full py-2.5 rounded-lg bg-emerald-500 text-white font-bold text-sm hover:bg-emerald-600 transition-colors">
                                    <i class="fas fa-check-circle mr-1"></i>批准，開通教練帳號
                                </button>
                            </form>
                            <form method="POST" onsubmit="return confirm('確定要拒絕「<?php echo addslashes(htmlspecialchars($pc['name'])); ?>」的教練申請嗎？拒絕後此帳號將被停用。');">
                                <input type="hidden" name="action" value="reject_coach">
                                <input type="hidden" name="coach_id" value="<?php echo $pc['id']; ?>">
                                <button type="submit" class="w-full py-2 rounded-lg bg-red-500/10 text-red-400 font-bold text-sm hover:bg-red-500/20 transition-colors border border-red-500/20">
                                    <i class="fas fa-times mr-1"></i>拒絕此申請
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <div class="glass-card overflow-hidden p-0" x-data="{ expandedCoach: null }">
            <div class="p-4 bg-slate-800/50 border-b border-white/5">
                <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-3">
                    <h3 class="font-bold text-white"><i class="fas fa-chalkboard-teacher mr-2 text-accent"></i>教練管理 <span class="text-slate-500 font-normal text-sm ml-1">(共 <?php echo $coach_total; ?> 位)</span></h3>
                    <form method="GET" class="flex items-center gap-2">
                        <input type="hidden" name="tab" value="coaches">
                        <div class="relative">
                            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-500 text-xs"></i>
                            <input type="text" name="cq" value="<?php echo htmlspecialchars($cq); ?>" 
                                   placeholder="搜尋姓名、帳號、Email、專長..."
                                   class="pl-9 pr-3 py-2 rounded-lg bg-slate-900/50 border border-white/10 text-white text-sm w-64 focus:border-accent/50 focus:outline-none">
                        </div>
                        <button type="submit" class="px-4 py-2 rounded-lg bg-accent/20 text-accent text-sm font-bold hover:bg-accent/30 transition-colors"><i class="fas fa-search mr-1"></i>查詢</button>
                        <?php if ($cq !== ''): ?>
                        <a href="?tab=coaches" class="px-3 py-2 rounded-lg bg-slate-700 text-slate-400 text-sm hover:text-white transition-colors"><i class="fas fa-times"></i></a>
                        <?php endif; ?>
                    </form>
                </div>
                <?php if ($cq !== ''): ?>
                <div class="mt-2 text-xs text-slate-400"><i class="fas fa-filter mr-1 text-amber-500"></i>搜尋「<span class="text-white"><?php echo htmlspecialchars($cq); ?></span>」— 找到 <?php echo $coach_total; ?> 筆結果</div>
                <?php endif; ?>
            </div>
            <div class="divide-y divide-white/5">
                <?php foreach ($coaches as $c): ?>
                <div class="hover:bg-white/5 transition-colors">
                    <div class="p-4 flex items-center gap-4 cursor-pointer" @click="expandedCoach = expandedCoach === <?php echo $c['id']; ?> ? null : <?php echo $c['id']; ?>">
                        <?php if ($c['avatar']): ?>
                            <img src="/assets/images/<?php echo htmlspecialchars($c['avatar']); ?>" class="w-10 h-10 rounded-full object-cover flex-shrink-0">
                        <?php else: ?>
                            <div class="w-10 h-10 rounded-full bg-slate-700 flex items-center justify-center text-slate-500 flex-shrink-0"><i class="fas fa-user-tie"></i></div>
                        <?php endif; ?>
                        <div class="flex-1 min-w-0">
                            <div class="flex items-center gap-2">
                                <span class="font-bold text-white"><?php echo htmlspecialchars($c['nickname'] ?: $c['name']); ?></span>
                                <?php if ($c['nickname'] && $c['name'] && $c['nickname'] !== $c['name']): ?>
                                    <span class="text-slate-500 text-xs">(<?php echo htmlspecialchars($c['name']); ?>)</span>
                                <?php endif; ?>
                            </div>
                            <div class="flex items-center gap-3 text-xs text-slate-400 mt-0.5">
                                <span class="text-accent"><?php echo htmlspecialchars($c['specialty'] ?? '未設定'); ?></span>
                                <?php if ($c['years_experience']): ?><span class="text-slate-500"><?php echo $c['years_experience']; ?> 年經驗</span><?php endif; ?>
                                <?php if ($c['email']): ?><span><i class="fas fa-envelope text-slate-600 mr-1"></i><?php echo htmlspecialchars($c['email']); ?></span><?php endif; ?>
                                <?php if ($c['phone']): ?><span><i class="fas fa-phone text-slate-600 mr-1"></i><?php echo htmlspecialchars($c['phone']); ?></span><?php endif; ?>
                            </div>
                        </div>
                        <div class="flex items-center gap-4 flex-shrink-0">
                            <div class="text-center">
                                <div class="font-bold text-slate-300">
                                    <?php echo $c['completed_count'] ?? 0; ?>/<span class="text-white"><?php echo $c['booking_count'] ?? 0; ?></span><?php if (($c['pending_count'] ?? 0) > 0): ?>/<span class="text-amber-400"><?php echo $c['pending_count']; ?></span><?php else: ?>/<span class="text-slate-600">0</span><?php endif; ?><?php if (($c['cancelled_count'] ?? 0) > 0): ?>/<span class="text-red-400"><?php echo $c['cancelled_count']; ?></span><?php else: ?>/<span class="text-slate-600">0</span><?php endif; ?>
                                </div>
                                <div class="text-[10px] text-slate-500">完成/總課/<span class="text-amber-500">未確認</span>/<span class="text-red-400">退課</span></div>
                            </div>
                            <a href="export.php?type=coach&id=<?php echo $c['id']; ?>" 
                               class="px-3 py-1.5 rounded-lg bg-green-500/10 hover:bg-green-500/20 border border-green-500/20 text-green-400 text-xs font-bold transition-all"
                               title="匯出此教練的課程記錄">
                                <i class="fas fa-file-excel"></i>
                            </a>
                            <span class="px-2 py-0.5 rounded text-xs bg-accent/20 text-accent">
                                <?php echo htmlspecialchars($c['coach_level'] ?: '未分級'); ?>
                            </span>
                            <span class="font-mono text-xs text-slate-400">NT$<?php echo number_format($c['base_hourly_rate'] ?? 0); ?>/hr</span>
                            <i class="fas fa-chevron-down text-slate-600 text-xs transition-transform" :class="expandedCoach === <?php echo $c['id']; ?> && 'rotate-180'"></i>
                        </div>
                    </div>
                    <!-- 展開詳情 -->
                    <div x-show="expandedCoach === <?php echo $c['id']; ?>" x-collapse class="px-4 pb-4">
                        <div class="bg-slate-900/50 rounded-xl p-4 space-y-3 text-xs">
                            <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                                <div>
                                    <div class="text-slate-500 mb-1">帳號</div>
                                    <div class="text-white"><?php echo htmlspecialchars($c['username']); ?></div>
                                </div>
                                <div>
                                    <div class="text-slate-500 mb-1">LINE ID</div>
                                    <div class="text-white"><?php echo htmlspecialchars($c['line_id'] ?? '-'); ?></div>
                                </div>
                                <div>
                                    <div class="text-slate-500 mb-1">居住地</div>
                                    <div class="text-white"><?php echo htmlspecialchars($c['residence'] ?? '-'); ?></div>
                                </div>
                                <div>
                                    <div class="text-slate-500 mb-1">註冊日期</div>
                                    <div class="text-white"><?php echo date('Y/m/d', strtotime($c['created_at'])); ?></div>
                                </div>
                            </div>
                            <?php if (!empty($c['certifications'])): ?>
                            <div>
                                <div class="text-slate-500 mb-1">持有證照</div>
                                <div class="text-white"><?php echo htmlspecialchars($c['certifications']); ?></div>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($c['achievements'])): ?>
                            <div>
                                <div class="text-slate-500 mb-1">成就/比賽經歷</div>
                                <div class="text-white"><?php echo htmlspecialchars($c['achievements']); ?></div>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($c['bio'])): ?>
                            <div>
                                <div class="text-slate-500 mb-1">自我介紹</div>
                                <div class="text-white"><?php echo nl2br(htmlspecialchars($c['bio'])); ?></div>
                            </div>
                            <?php endif; ?>
                        </div>
                        <div class="flex items-center gap-3 mt-3">
                            <form method="POST" class="flex gap-1 items-center">
                                <input type="hidden" name="action" value="set_coach_pricing">
                                <input type="hidden" name="coach_id" value="<?php echo $c['id']; ?>">
                                <input type="text" name="coach_level" value="<?php echo htmlspecialchars($c['coach_level'] ?? ''); ?>" class="text-xs bg-slate-800 border-slate-700 rounded px-2 py-1.5 w-28" placeholder="教練等級">
                                <span class="text-slate-500 text-xs">NT$</span>
                                <input type="number" name="base_hourly_rate" value="<?php echo intval($c['base_hourly_rate'] ?? 0); ?>" class="w-20 text-xs bg-slate-800 border-slate-700 rounded px-2 py-1.5 font-mono">
                                <button type="submit" class="px-3 py-1.5 rounded bg-accent/20 text-accent text-xs font-bold hover:bg-accent/30"><i class="fas fa-save mr-1"></i>更新</button>
                            </form>
                            <form method="POST" class="flex gap-1 flex-1">
                                <input type="hidden" name="action" value="update_note">
                                <input type="hidden" name="user_id" value="<?php echo $c['id']; ?>">
                                <input type="text" name="admin_note" value="<?php echo htmlspecialchars($c['admin_note'] ?? ''); ?>" class="flex-1 text-xs bg-slate-800 border-slate-700 rounded px-3 py-1.5" placeholder="管理員備註...">
                                <button type="submit" class="px-3 py-1.5 rounded bg-slate-700 text-slate-400 hover:text-accent text-xs"><i class="fas fa-save"></i></button>
                            </form>
                            <form method="POST" class="inline" onsubmit="return confirm('確定註銷教練「<?php echo addslashes(htmlspecialchars($c['name'])); ?>」？');">
                                <input type="hidden" name="action" value="deactivate_user">
                                <input type="hidden" name="user_id" value="<?php echo $c['id']; ?>">
                                <button type="submit" class="px-3 py-1.5 rounded bg-orange-500/10 text-orange-400 hover:bg-orange-500/20 text-xs"><i class="fas fa-ban mr-1"></i>註銷</button>
                            </form>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php if (empty($coaches)): ?>
                <div class="p-12 text-center text-slate-500">
                    <i class="fas fa-chalkboard-teacher text-4xl mb-3"></i>
                    <p><?php echo $cq !== '' ? '沒有符合條件的教練' : '目前沒有教練'; ?></p>
                </div>
                <?php endif; ?>
            </div>
            <?php if ($coach_pages > 1): ?>
            <div class="p-4 border-t border-white/5 flex items-center justify-between">
                <div class="text-xs text-slate-500">第 <?php echo $cp_page; ?> / <?php echo $coach_pages; ?> 頁，共 <?php echo $coach_total; ?> 筆</div>
                <div class="flex items-center gap-1">
                    <?php
                    $cq_param = $cq !== '' ? '&cq=' . urlencode($cq) : '';
                    if ($cp_page > 1): ?>
                    <a href="?tab=coaches&cp=1<?php echo $cq_param; ?>" class="w-8 h-8 rounded-lg bg-slate-700 hover:bg-slate-600 text-slate-400 hover:text-white flex items-center justify-center text-xs transition-colors"><i class="fas fa-angle-double-left"></i></a>
                    <a href="?tab=coaches&cp=<?php echo $cp_page - 1; ?><?php echo $cq_param; ?>" class="w-8 h-8 rounded-lg bg-slate-700 hover:bg-slate-600 text-slate-400 hover:text-white flex items-center justify-center text-xs transition-colors"><i class="fas fa-angle-left"></i></a>
                    <?php endif;
                    $c_start = max(1, $cp_page - 2);
                    $c_end = min($coach_pages, $cp_page + 2);
                    for ($p = $c_start; $p <= $c_end; $p++): ?>
                    <a href="?tab=coaches&cp=<?php echo $p; ?><?php echo $cq_param; ?>" class="w-8 h-8 rounded-lg flex items-center justify-center text-xs font-bold transition-colors <?php echo $p === $cp_page ? 'bg-accent text-white' : 'bg-slate-700 hover:bg-slate-600 text-slate-400 hover:text-white'; ?>"><?php echo $p; ?></a>
                    <?php endfor;
                    if ($cp_page < $coach_pages): ?>
                    <a href="?tab=coaches&cp=<?php echo $cp_page + 1; ?><?php echo $cq_param; ?>" class="w-8 h-8 rounded-lg bg-slate-700 hover:bg-slate-600 text-slate-400 hover:text-white flex items-center justify-center text-xs transition-colors"><i class="fas fa-angle-right"></i></a>
                    <a href="?tab=coaches&cp=<?php echo $coach_pages; ?><?php echo $cq_param; ?>" class="w-8 h-8 rounded-lg bg-slate-700 hover:bg-slate-600 text-slate-400 hover:text-white flex items-center justify-center text-xs transition-colors"><i class="fas fa-angle-double-right"></i></a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php endif; ?>

    <?php if ($tab === 'faq'): ?>
    <div class="space-y-8">
        <!-- 頁面位置示意 -->
        <div class="rounded-2xl overflow-hidden border border-white/5">
            <div class="bg-gradient-to-r from-amber-500/10 via-orange-500/5 to-transparent p-5 flex items-center gap-4">
                <div class="w-12 h-12 rounded-xl bg-amber-500/20 flex items-center justify-center flex-shrink-0">
                    <i class="fas fa-question-circle text-amber-400 text-xl"></i>
                </div>
                <div>
                    <h3 class="text-white font-bold text-sm">對應首頁位置：最下方 FAQ 展開式問答</h3>
                    <p class="text-slate-400 text-xs mt-0.5">學員可點擊問題展開看答案，適合放上課流程、取消政策、付費方式等</p>
                </div>
            </div>
        </div>

        <!-- 新增表單 -->
        <div class="glass-card rounded-2xl overflow-hidden" x-data="{ showAdd: false }">
            <button type="button" @click="showAdd = !showAdd" class="w-full flex items-center justify-between px-6 py-4 bg-amber-500/5 hover:bg-amber-500/10 transition-colors cursor-pointer">
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-lg bg-amber-500/20 text-amber-400 flex items-center justify-center"><i class="fas fa-plus text-sm"></i></div>
                    <span class="text-white font-bold text-sm">新增一筆常見問題</span>
                </div>
                <i class="fas fa-chevron-down text-slate-500 text-xs transition-transform" :class="showAdd && 'rotate-180'"></i>
            </button>
            <div x-show="showAdd" x-collapse>
                <form method="POST" class="p-6 space-y-4 border-t border-white/5">
                    <input type="hidden" name="action" value="add_faq">
                    <input type="hidden" name="_redirect_tab" value="faq">
                    <div>
                        <label class="text-xs text-slate-400 block mb-1.5 font-medium"><i class="fas fa-comment-dots text-amber-500/50 mr-1"></i>問題（學員會看到的標題）</label>
                        <input type="text" name="question" required class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="例如：如何預約課程？">
                    </div>
                    <div>
                        <label class="text-xs text-slate-400 block mb-1.5 font-medium"><i class="fas fa-align-left text-amber-500/50 mr-1"></i>回答（點開後顯示的內容）</label>
                        <textarea name="answer" required rows="3" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="例如：登入後點選「預約課程」，選擇教練和時段即可完成預約。"></textarea>
                    </div>
                    <div class="flex items-end gap-4">
                        <div class="w-32">
                            <label class="text-xs text-slate-400 block mb-1.5 font-medium">排序</label>
                            <input type="number" name="sort_order" value="0" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm">
                        </div>
                        <button type="submit" class="btn btn-primary px-6"><i class="fas fa-plus mr-1"></i>新增問答</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- FAQ 列表 -->
        <div>
            <h4 class="text-xs text-slate-500 font-medium mb-4">目前的問答（共 <?php echo $faq_total; ?> 筆，第 <?php echo $faq_page; ?>/<?php echo max(1, $faq_total_pages); ?> 頁）</h4>
            <div class="space-y-3">
                <?php foreach ($faqs as $i => $faq): ?>
                <div class="glass-card rounded-2xl overflow-hidden" x-data="{ editing: false }">
                    <!-- 顯示模式 -->
                    <div x-show="!editing" class="p-5">
                        <div class="flex items-start justify-between gap-4">
                            <div class="flex-1">
                                <div class="flex items-center gap-2 mb-1.5">
                                    <span class="w-6 h-6 rounded-md bg-amber-500/20 text-amber-400 flex items-center justify-center text-[11px] font-black flex-shrink-0"><?php echo ($faq_offset + $i + 1); ?></span>
                                    <?php if (!empty($faq['is_pinned'])): ?>
                                    <i class="fas fa-thumbtack text-red-400 text-xs" title="已置頂"></i>
                                    <?php endif; ?>
                                    <h4 class="text-white font-bold text-sm"><?php echo htmlspecialchars($faq['question']); ?></h4>
                                    <?php if (empty($faq['is_active'])): ?>
                                    <span class="px-1.5 py-0.5 rounded bg-slate-700 text-slate-500 text-[10px]">已隱藏</span>
                                    <?php endif; ?>
                                </div>
                                <p class="text-slate-400 text-sm ml-8 leading-relaxed"><?php echo nl2br(htmlspecialchars($faq['answer'])); ?></p>
                            </div>
                            <div class="flex items-center gap-1 flex-shrink-0">
                                <form method="POST" class="inline">
                                    <input type="hidden" name="action" value="pin_faq">
                                    <input type="hidden" name="_redirect_tab" value="faq">
                                    <input type="hidden" name="faq_id" value="<?php echo $faq['id']; ?>">
                                    <button type="submit" class="w-8 h-8 rounded-lg hover:bg-slate-700/50 flex items-center justify-center transition-colors <?php echo !empty($faq['is_pinned']) ? 'text-red-400' : 'text-slate-600'; ?>" title="<?php echo !empty($faq['is_pinned']) ? '取消置頂' : '置頂此問答'; ?>">
                                        <i class="fas fa-thumbtack text-xs"></i>
                                    </button>
                                </form>
                                <form method="POST" class="inline">
                                    <input type="hidden" name="action" value="toggle_faq">
                                    <input type="hidden" name="_redirect_tab" value="faq">
                                    <input type="hidden" name="faq_id" value="<?php echo $faq['id']; ?>">
                                    <button type="submit" class="w-8 h-8 rounded-lg hover:bg-slate-700/50 flex items-center justify-center transition-colors <?php echo $faq['is_active'] ? 'text-emerald-400' : 'text-slate-600'; ?>" title="<?php echo $faq['is_active'] ? '點擊隱藏' : '點擊顯示'; ?>">
                                        <i class="fas fa-<?php echo $faq['is_active'] ? 'eye' : 'eye-slash'; ?> text-xs"></i>
                                    </button>
                                </form>
                                <button @click="editing = true" class="w-8 h-8 rounded-lg text-slate-500 hover:text-blue-400 hover:bg-blue-500/10 flex items-center justify-center transition-colors" title="編輯">
                                    <i class="fas fa-pen text-xs"></i>
                                </button>
                                <form method="POST" onsubmit="return confirm('確定要刪除「<?php echo addslashes(htmlspecialchars($faq['question'])); ?>」嗎？');" class="inline">
                                    <input type="hidden" name="action" value="delete_faq">
                                    <input type="hidden" name="_redirect_tab" value="faq">
                                    <input type="hidden" name="faq_id" value="<?php echo $faq['id']; ?>">
                                    <button type="submit" class="w-8 h-8 rounded-lg text-slate-500 hover:text-red-400 hover:bg-red-500/10 flex items-center justify-center transition-colors" title="刪除">
                                        <i class="fas fa-trash text-xs"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                    <!-- 編輯模式 -->
                    <div x-show="editing" x-cloak>
                        <div class="px-5 py-3 bg-blue-500/5 border-b border-white/5 flex items-center gap-2 text-blue-400 text-xs font-bold">
                            <i class="fas fa-pen"></i>編輯問答 #<?php echo $i + 1; ?>
                        </div>
                        <form method="POST" class="p-5 space-y-3">
                            <input type="hidden" name="action" value="update_faq">
                            <input type="hidden" name="_redirect_tab" value="faq">
                            <input type="hidden" name="faq_id" value="<?php echo $faq['id']; ?>">
                            <div>
                                <label class="text-xs text-slate-400 block mb-1">問題</label>
                                <input type="text" name="question" required value="<?php echo htmlspecialchars($faq['question']); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm">
                            </div>
                            <div>
                                <label class="text-xs text-slate-400 block mb-1">回答</label>
                                <textarea name="answer" required rows="3" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm"><?php echo htmlspecialchars($faq['answer']); ?></textarea>
                            </div>
                            <div class="flex items-center gap-3">
                                <div class="w-24">
                                    <label class="text-xs text-slate-400 block mb-1">排序</label>
                                    <input type="number" name="sort_order" value="<?php echo $faq['sort_order']; ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm">
                                </div>
                                <div class="flex gap-2 mt-5">
                                    <button type="submit" class="px-4 py-2 rounded-lg bg-blue-500/20 text-blue-400 hover:bg-blue-500/30 text-sm font-bold transition-colors"><i class="fas fa-save mr-1"></i>儲存</button>
                                    <button type="button" @click="editing = false" class="px-4 py-2 rounded-lg bg-slate-700/50 text-slate-400 hover:text-white text-sm font-bold transition-colors">取消</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php if (empty($faqs)): ?>
                <div class="text-center py-12 text-slate-500 bg-slate-800/20 rounded-xl border border-dashed border-white/10">
                    <i class="fas fa-question-circle text-4xl mb-3 text-slate-600"></i>
                    <div class="font-bold mb-1">還沒有任何常見問題</div>
                    <div class="text-sm">點擊上方「新增」按鈕來建立第一筆問答</div>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- 分頁控制 -->
            <?php if ($faq_total_pages > 1): ?>
            <div class="flex items-center justify-center gap-2 mt-6">
                <?php if ($faq_page > 1): ?>
                <a href="?tab=faq&faq_page=<?php echo $faq_page - 1; ?>" class="px-3 py-2 rounded-lg bg-slate-700/50 text-slate-300 hover:bg-slate-700 text-sm transition-colors">
                    <i class="fas fa-chevron-left"></i> 上一頁
                </a>
                <?php endif; ?>
                
                <div class="flex items-center gap-1">
                    <?php for ($p = max(1, $faq_page - 2); $p <= min($faq_total_pages, $faq_page + 2); $p++): ?>
                    <a href="?tab=faq&faq_page=<?php echo $p; ?>" class="w-8 h-8 rounded-lg flex items-center justify-center text-sm font-bold transition-colors <?php echo $p == $faq_page ? 'bg-accent text-white' : 'bg-slate-700/30 text-slate-400 hover:bg-slate-700/50'; ?>">
                        <?php echo $p; ?>
                    </a>
                    <?php endfor; ?>
                </div>
                
                <?php if ($faq_page < $faq_total_pages): ?>
                <a href="?tab=faq&faq_page=<?php echo $faq_page + 1; ?>" class="px-3 py-2 rounded-lg bg-slate-700/50 text-slate-300 hover:bg-slate-700 text-sm transition-colors">
                    下一頁 <i class="fas fa-chevron-right"></i>
                </a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php endif; ?>

    <?php if ($tab === 'blocks'): ?>
    <div class="space-y-6">
            <div class="bg-green-500/5 border border-green-500/10 rounded-xl p-4 flex items-start gap-3">
                <i class="fas fa-lightbulb text-green-400 mt-0.5"></i>
                <p class="text-slate-400 text-sm leading-relaxed">這裡管理的是首頁<strong class="text-white">「我們的服務」那一排卡片</strong>（通常 3 格）。每張卡片有標題、描述、圖示和顏色。您可以自由增減來展示不同的課程類型或服務特色。</p>
            </div>
            <div class="glass-card p-6 border-l-4 border-l-green-500">
                <h3 class="text-lg font-bold text-white mb-1"><i class="fas fa-plus-circle text-green-400 mr-2"></i>新增一張服務卡片</h3>
                <p class="text-slate-500 text-xs mb-4">新增後會顯示在首頁的服務介紹區</p>
                <form method="POST" class="space-y-4">
                    <input type="hidden" name="action" value="add_homepage_block">
                    <div class="grid md:grid-cols-2 gap-4">
                        <div>
                            <label class="text-sm text-slate-300 block mb-1.5 font-medium">卡片標題 *</label>
                            <input type="text" name="title" required class="bg-slate-900" placeholder="例如：一對一教學、團體課程、比賽培訓">
                        </div>
                        <div>
                            <label class="text-sm text-slate-300 block mb-1.5 font-medium">卡片小圖示</label>
                            <select name="icon" class="bg-slate-900">
                                <option value="fa-user-graduate">🎓 學生帽（教學）</option>
                                <option value="fa-users">👥 多人（團體）</option>
                                <option value="fa-trophy">🏆 獎盃（比賽）</option>
                                <option value="fa-star">⭐ 星星</option>
                                <option value="fa-heart">❤️ 愛心</option>
                                <option value="fa-bolt">⚡ 閃電</option>
                                <option value="fa-child">🧒 兒童</option>
                                <option value="fa-dumbbell">💪 健身</option>
                                <option value="fa-calendar-alt">📅 行事曆</option>
                                <option value="fa-map-marker-alt">📍 定位</option>
                            </select>
                            <p class="text-xs text-slate-600 mt-1">選一個代表這張卡片的小圖案</p>
                        </div>
                    </div>
                    <div>
                        <label class="text-sm text-slate-300 block mb-1.5 font-medium">說明文字 *</label>
                        <textarea name="description" required rows="2" class="bg-slate-900" placeholder="例如：針對個人程度與目標，量身打造專屬課程，快速提升球技。"></textarea>
                        <p class="text-xs text-slate-600 mt-1">簡短描述這個服務的特色，建議 20-40 字</p>
                    </div>
                    <div class="grid md:grid-cols-4 gap-4">
                        <div>
                            <label class="text-sm text-slate-300 block mb-1.5 font-medium">卡片顏色</label>
                            <select name="color" class="bg-slate-900">
                                <option value="green">🟢 綠色</option>
                                <option value="blue">🔵 藍色</option>
                                <option value="purple">🟣 紫色</option>
                                <option value="orange">🟠 橘色</option>
                                <option value="pink">🩷 粉紅</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-sm text-slate-300 block mb-1.5 font-medium">點擊後開啟網址</label>
                            <input type="text" name="link_url" class="bg-slate-900" placeholder="選填，例如報名連結">
                        </div>
                        <div>
                            <label class="text-sm text-slate-300 block mb-1.5 font-medium">按鈕文字</label>
                            <input type="text" name="link_text" class="bg-slate-900" placeholder="例如：了解更多" value="了解更多">
                        </div>
                        <div>
                            <label class="text-sm text-slate-300 block mb-1.5 font-medium">顯示順序</label>
                            <input type="number" name="sort_order" value="0" class="bg-slate-900">
                            <p class="text-xs text-slate-600 mt-1">數字小的在左邊</p>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-plus mr-1"></i>新增這張卡片</button>
                </form>
            </div>

            <h4 class="text-white font-bold text-sm flex items-center gap-2"><i class="fas fa-th-large text-slate-500"></i>目前首頁顯示的卡片（<?php echo count($homepage_blocks); ?> 張）</h4>
            <div class="grid md:grid-cols-3 gap-4">
                <?php foreach ($homepage_blocks as $block): ?>
                <div class="bg-slate-800/40 rounded-xl p-5 border border-white/5 relative group">
                    <form method="POST" onsubmit="return confirm('確定要刪除「<?php echo addslashes(htmlspecialchars($block['title'])); ?>」這張卡片嗎？');" class="absolute top-3 right-3 opacity-0 group-hover:opacity-100 transition-opacity">
                        <input type="hidden" name="action" value="delete_homepage_block">
                        <input type="hidden" name="block_id" value="<?php echo $block['id']; ?>">
                        <button type="submit" class="text-slate-500 hover:text-red-400 p-1" title="刪除此卡片"><i class="fas fa-trash"></i></button>
                    </form>
                    <div class="w-10 h-10 rounded-lg bg-<?php echo htmlspecialchars($block['color']); ?>-500/20 text-<?php echo htmlspecialchars($block['color']); ?>-400 flex items-center justify-center mb-3">
                        <i class="fas <?php echo htmlspecialchars($block['icon']); ?>"></i>
                    </div>
                    <div class="text-white font-bold"><?php echo htmlspecialchars($block['title']); ?></div>
                    <div class="text-slate-400 text-sm mt-1"><?php echo htmlspecialchars($block['description']); ?></div>
                    <div class="text-slate-600 text-xs mt-3 pt-2 border-t border-white/5">順序 <?php echo $block['sort_order']; ?> · <?php echo $block['link_url'] ? '有連結' : '無連結'; ?></div>
                </div>
                <?php endforeach; ?>
                <?php if (empty($homepage_blocks)): ?>
                <div class="md:col-span-3 text-center py-12 text-slate-500 bg-slate-800/20 rounded-xl border border-dashed border-white/10">
                    <i class="fas fa-th-large text-4xl mb-3 text-slate-600"></i>
                    <div class="font-bold mb-1">首頁還沒有服務介紹卡片</div>
                    <div class="text-sm">建議新增 3 張卡片來介紹你們的服務特色</div>
                </div>
                <?php endif; ?>
            </div>
    </div>

    <?php endif; ?>

    <?php if ($tab === 'referral'): ?>
    <div class="space-y-6">
            <div class="bg-blue-500/5 border border-blue-500/10 rounded-xl p-4 flex items-start gap-3">
                <i class="fas fa-lightbulb text-blue-400 mt-0.5"></i>
                <p class="text-slate-400 text-sm leading-relaxed">這裡管理的是<strong class="text-white">會員註冊時「如何認識我們」的下拉選單選項</strong>。可以幫助您了解學員是從哪個管道知道我們的。新增的選項會立即出現在註冊頁面。</p>
            </div>
            <div class="glass-card p-6 border-l-4 border-l-blue-500">
                <h3 class="text-lg font-bold text-white mb-1"><i class="fas fa-plus-circle text-blue-400 mr-2"></i>新增一個來源選項</h3>
                <p class="text-slate-500 text-xs mb-4">註冊頁面的下拉選單會多出這個選項</p>
                <form method="POST" class="flex gap-4 items-end flex-wrap">
                    <input type="hidden" name="action" value="add_referral">
                    <div class="flex-1 min-w-[200px]">
                        <label class="text-sm text-slate-300 block mb-1.5 font-medium">選項名稱 *</label>
                        <input type="text" name="name" required class="bg-slate-900" placeholder="例如：YouTube、Line 群組、朋友介紹">
                    </div>
                    <div class="w-28">
                        <label class="text-sm text-slate-300 block mb-1.5 font-medium">顯示順序</label>
                        <input type="number" name="sort_order" value="0" class="bg-slate-900">
                    </div>
                    <button type="submit" class="btn btn-primary whitespace-nowrap"><i class="fas fa-plus mr-1"></i>新增選項</button>
                </form>
            </div>

            <h4 class="text-white font-bold text-sm flex items-center gap-2"><i class="fas fa-list text-slate-500"></i>目前的選項（<?php echo count($referral_sources); ?> 個）</h4>
            <div class="flex flex-wrap gap-3">
                <?php foreach ($referral_sources as $rs): ?>
                <div class="bg-slate-800/40 rounded-xl px-4 py-3 border border-white/5 flex items-center gap-3 group hover:border-blue-500/20 transition-colors">
                    <i class="fas fa-grip-vertical text-slate-700"></i>
                    <span class="text-white font-medium"><?php echo htmlspecialchars($rs['name']); ?></span>
                    <form method="POST" onsubmit="return confirm('確定要從選單中移除「<?php echo addslashes(htmlspecialchars($rs['name'])); ?>」嗎？');" class="opacity-0 group-hover:opacity-100 transition-opacity">
                        <input type="hidden" name="action" value="delete_referral">
                        <input type="hidden" name="referral_id" value="<?php echo $rs['id']; ?>">
                        <button type="submit" class="text-slate-500 hover:text-red-400 text-sm p-1" title="移除此選項"><i class="fas fa-times"></i></button>
                    </form>
                </div>
                <?php endforeach; ?>
                <?php if (empty($referral_sources)): ?>
                <div class="text-center py-10 text-slate-500 w-full bg-slate-800/20 rounded-xl border border-dashed border-white/10">
                    <i class="fas fa-hand-holding-heart text-4xl mb-3 text-slate-600"></i>
                    <div class="font-bold mb-1">還沒有任何選項</div>
                    <div class="text-sm">建議加入常見來源如：Google 搜尋、Facebook、朋友推薦等</div>
                </div>
                <?php endif; ?>
            </div>
    </div>

    <?php endif; ?>


    <?php if ($tab === 'hp_hero'): ?>
    <div class="space-y-8" x-data="{ showCards: false }">
        <!-- 頁面位置示意 -->
        <div class="rounded-2xl overflow-hidden border border-white/5">
            <div class="bg-gradient-to-r from-emerald-500/10 via-teal-500/5 to-transparent p-5 flex items-center gap-4">
                <div class="w-12 h-12 rounded-xl bg-emerald-500/20 flex items-center justify-center flex-shrink-0">
                    <i class="fas fa-desktop text-emerald-400 text-xl"></i>
                </div>
                <div>
                    <h3 class="text-white font-bold text-sm">對應首頁位置：最頂部大圖 + 數字橫幅</h3>
                    <p class="text-slate-400 text-xs mt-0.5">打開網站時第一眼看到的區域，包含標題、按鈕和統計數字</p>
                </div>
            </div>
            <div class="bg-slate-900/40 px-5 py-3 flex items-center gap-6 text-xs text-slate-500 border-t border-white/5">
                <span class="flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-emerald-500"></span>大標題文字</span>
                <span class="flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-blue-500"></span>按鈕連結</span>
                <span class="flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-purple-500"></span>浮動卡片</span>
                <span class="flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-amber-500"></span>數據統計</span>
            </div>
        </div>

        <form method="POST" enctype="multipart/form-data" class="space-y-6">
            <input type="hidden" name="action" value="update_homepage_settings">

            <!-- ❶ 標題文字 -->
            <div class="glass-card rounded-2xl overflow-hidden">
                <div class="flex items-center gap-3 px-6 py-4 border-b border-white/5 bg-emerald-500/5">
                    <div class="w-8 h-8 rounded-lg bg-emerald-500/20 text-emerald-400 flex items-center justify-center text-sm font-black">1</div>
                    <div>
                        <h3 class="text-white font-bold text-sm">標題與說明</h3>
                        <p class="text-slate-500 text-xs">首頁最醒目的大標題和說明文字</p>
                    </div>
                </div>
                <div class="p-6 space-y-4">
                    <div class="grid md:grid-cols-2 gap-4">
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5 font-medium"><i class="fas fa-tag text-emerald-500/50 mr-1"></i>標語徽章</label>
                            <input type="text" name="ss_hero_badge" value="<?php echo htmlspecialchars(ss('hero_badge')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="如：全台最大網球教學團隊">
                            <p class="text-[11px] text-slate-600 mt-1">左上角的綠色小標籤</p>
                        </div>
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5 font-medium"><i class="fas fa-image text-emerald-500/50 mr-1"></i>Logo 圖片上傳</label>
                            <?php if (ss('hero_logo_file')): ?>
                            <div class="mb-2 p-2 rounded-lg bg-slate-800/50 border border-white/5">
                                <img src="/assets/images/<?php echo htmlspecialchars(ss('hero_logo_file')); ?>" class="h-16 mb-1">
                                <p class="text-xs text-slate-500">目前 Logo</p>
                            </div>
                            <?php endif; ?>
                            <input type="file" name="hero_logo_upload" accept="image/*" class="block w-full text-sm text-slate-400 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-emerald-500/10 file:text-emerald-400 hover:file:bg-emerald-500/20">
                            <p class="text-[11px] text-slate-600 mt-1">建議尺寸：高度 80-100px，PNG 透明背景</p>
                        </div>
                    </div>
                    <div class="grid md:grid-cols-2 gap-4">
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5 font-medium"><i class="fas fa-heading text-emerald-500/50 mr-1"></i>大標題 第一行</label>
                            <input type="text" name="ss_hero_title_1" value="<?php echo htmlspecialchars(ss('hero_title_1')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm font-bold text-lg" placeholder="專業網球教學">
                        </div>
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5 font-medium"><i class="fas fa-heading text-emerald-500/50 mr-1"></i>大標題 第二行 <span class="text-emerald-400">(綠色漸層)</span></label>
                            <input type="text" name="ss_hero_title_2" value="<?php echo htmlspecialchars(ss('hero_title_2')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm font-bold text-lg text-emerald-400" placeholder="從這裡開始">
                        </div>
                    </div>
                    <div>
                        <label class="text-xs text-slate-400 block mb-1.5 font-medium"><i class="fas fa-align-left text-emerald-500/50 mr-1"></i>說明文字</label>
                        <textarea name="ss_hero_desc" rows="2" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="標題下方的描述..."><?php echo htmlspecialchars(ss('hero_desc')); ?></textarea>
                    </div>
                    <div>
                        <label class="text-xs text-slate-400 block mb-1.5 font-medium"><i class="fas fa-panorama text-emerald-500/50 mr-1"></i>背景圖片上傳</label>
                        <?php if (ss('hero_bg_image_file')): ?>
                        <div class="mb-2 p-2 rounded-lg bg-slate-800/50 border border-white/5">
                            <img src="/assets/images/<?php echo htmlspecialchars(ss('hero_bg_image_file')); ?>" class="w-full h-32 object-cover rounded-lg mb-1">
                            <p class="text-xs text-slate-500">目前背景圖</p>
                        </div>
                        <?php endif; ?>
                        <input type="file" name="hero_bg_upload" accept="image/*" class="block w-full text-sm text-slate-400 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-emerald-500/10 file:text-emerald-400 hover:file:bg-emerald-500/20">
                        <p class="text-[11px] text-slate-600 mt-1">建議尺寸：1920x1080px 或更大，橫向構圖</p>
                        <?php if (ss('hero_bg_image_file')): ?>
                        <form method="POST" class="mt-2" onsubmit="return confirm('確定要恢復預設背景圖片？');">
                            <input type="hidden" name="action" value="reset_hero_bg">
                            <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-700 text-slate-300 hover:bg-red-500/20 hover:text-red-400 text-xs font-medium transition-all">
                                <i class="fas fa-undo mr-1"></i>恢復預設背景圖
                            </button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- ❷ 按鈕 -->
            <div class="glass-card rounded-2xl overflow-hidden">
                <div class="flex items-center gap-3 px-6 py-4 border-b border-white/5 bg-blue-500/5">
                    <div class="w-8 h-8 rounded-lg bg-blue-500/20 text-blue-400 flex items-center justify-center text-sm font-black">2</div>
                    <div>
                        <h3 class="text-white font-bold text-sm">按鈕與聯絡方式</h3>
                        <p class="text-slate-500 text-xs">訪客看到的 CTA 按鈕和聯絡資訊</p>
                    </div>
                </div>
                <div class="p-6 space-y-4">
                    <div class="grid md:grid-cols-2 gap-4">
                        <div class="p-4 rounded-xl bg-emerald-500/5 border border-emerald-500/10 space-y-3">
                            <div class="flex items-center gap-2 text-emerald-400 text-xs font-bold"><i class="fas fa-star"></i>主按鈕（綠色）</div>
                            <div>
                                <label class="text-xs text-slate-400 block mb-1">按鈕文字</label>
                                <input type="text" name="ss_hero_cta1_text" value="<?php echo htmlspecialchars(ss('hero_cta1_text')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="立即預約體驗">
                            </div>
                            <div>
                                <label class="text-xs text-slate-400 block mb-1">連結網址</label>
                                <input type="url" name="ss_hero_cta1_url" value="<?php echo htmlspecialchars(ss('hero_cta1_url')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="https://...">
                            </div>
                        </div>
                        <div class="p-4 rounded-xl bg-slate-500/5 border border-slate-500/10 space-y-3">
                            <div class="flex items-center gap-2 text-slate-400 text-xs font-bold"><i class="fas fa-circle"></i>次按鈕（透明邊框）</div>
                            <div>
                                <label class="text-xs text-slate-400 block mb-1">按鈕文字</label>
                                <input type="text" name="ss_hero_cta2_text" value="<?php echo htmlspecialchars(ss('hero_cta2_text')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="了解更多">
                            </div>
                            <div>
                                <label class="text-xs text-slate-400 block mb-1">連結網址</label>
                                <input type="text" name="ss_hero_cta2_url" value="<?php echo htmlspecialchars(ss('hero_cta2_url')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="#about">
                            </div>
                        </div>
                    </div>
                    <div class="grid md:grid-cols-2 gap-4">
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5 font-medium"><i class="fas fa-phone text-blue-500/50 mr-1"></i>聯絡電話</label>
                            <input type="text" name="ss_hero_phone" value="<?php echo htmlspecialchars(ss('hero_phone')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="0981-881-799">
                        </div>
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5 font-medium"><i class="fas fa-envelope text-blue-500/50 mr-1"></i>Email</label>
                            <input type="email" name="ss_hero_email" value="<?php echo htmlspecialchars(ss('hero_email')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="info@example.com">
                        </div>
                    </div>
                </div>
            </div>

            <!-- 儲存按鈕 -->
            <div class="flex justify-end">
                <button type="submit" class="px-8 py-3 rounded-xl bg-gradient-to-r from-emerald-500 to-green-600 text-white font-bold shadow-lg shadow-emerald-500/25 hover:shadow-emerald-500/40 hover:scale-105 transition-all">
                    <i class="fas fa-save mr-2"></i>儲存主視覺設定
                </button>
            </div>
        </form>

        <!-- CTA 按鈕管理（獨立區塊） -->
        <div class="glass-card rounded-2xl overflow-hidden" x-data="{ showAddCta: false, editingCta: null }">
            <div class="flex items-center justify-between px-6 py-4 border-b border-white/5 bg-blue-500/5">
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-lg bg-blue-500/20 text-blue-400 flex items-center justify-center text-sm font-black">
                        <i class="fas fa-mouse-pointer"></i>
                    </div>
                    <div>
                        <h3 class="text-white font-bold text-sm">CTA 按鈕管理</h3>
                        <p class="text-slate-500 text-xs">動態新增、編輯、排序首頁行動呼籲按鈕</p>
                    </div>
                </div>
                <button type="button" @click="showAddCta = !showAddCta" class="px-4 py-2 rounded-lg bg-blue-500/20 text-blue-400 hover:bg-blue-500/30 text-sm font-bold transition-colors">
                    <i class="fas fa-plus mr-1"></i>新增按鈕
                </button>
            </div>
            
            <!-- 新增表單 -->
            <div x-show="showAddCta" x-collapse class="border-b border-white/5">
                <form method="POST" class="p-6 space-y-4 bg-slate-900/30">
                    <input type="hidden" name="action" value="add_cta_button">
                    <input type="hidden" name="_redirect_tab" value="hp_hero">
                    <div class="grid md:grid-cols-2 gap-4">
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5">按鈕文字</label>
                            <input type="text" name="button_text" required class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="立即報名">
                        </div>
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5">連結網址</label>
                            <input type="text" name="button_url" required class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="https://...">
                        </div>
                    </div>
                    <div class="grid md:grid-cols-3 gap-4">
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5">按鈕樣式</label>
                            <select name="button_style" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm">
                                <option value="primary">主要（綠色漸層）</option>
                                <option value="secondary">次要（透明邊框）</option>
                                <option value="outline">外框（白色邊框）</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5">圖示</label>
                            <input type="text" name="button_icon" value="fa-arrow-right" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="fa-arrow-right">
                        </div>
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5">排序</label>
                            <input type="number" name="sort_order" value="0" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm">
                        </div>
                    </div>
                    <div class="flex gap-2">
                        <button type="submit" class="px-4 py-2 rounded-lg bg-blue-500/20 text-blue-400 hover:bg-blue-500/30 text-sm font-bold">
                            <i class="fas fa-plus mr-1"></i>新增
                        </button>
                        <button type="button" @click="showAddCta = false" class="px-4 py-2 rounded-lg bg-slate-700 text-slate-300 hover:bg-slate-600 text-sm">取消</button>
                    </div>
                </form>
            </div>

            <!-- 按鈕列表 -->
            <div class="p-6">
                <?php if (empty($cta_buttons)): ?>
                <div class="text-center py-8 text-slate-500">
                    <i class="fas fa-mouse-pointer text-3xl mb-2"></i>
                    <p class="text-sm">尚無 CTA 按鈕，點擊上方「新增按鈕」開始</p>
                </div>
                <?php else: ?>
                <div class="space-y-3">
                    <?php foreach ($cta_buttons as $btn): ?>
                    <div class="flex items-center gap-3 p-4 rounded-xl bg-slate-800/30 border border-white/5 hover:border-blue-500/20 transition-all">
                        <div class="flex-1">
                            <div class="flex items-center gap-2 mb-1">
                                <span class="px-2 py-0.5 rounded text-xs font-bold <?php echo $btn['button_style'] === 'primary' ? 'bg-emerald-500/20 text-emerald-400' : ($btn['button_style'] === 'secondary' ? 'bg-slate-700 text-slate-300' : 'bg-white/10 text-white'); ?>">
                                    <?php echo $btn['button_style']; ?>
                                </span>
                                <span class="text-white font-bold"><?php echo htmlspecialchars($btn['button_text']); ?></span>
                                <?php if (!$btn['is_active']): ?>
                                <span class="px-2 py-0.5 rounded-full bg-slate-700 text-slate-500 text-[10px]">已停用</span>
                                <?php endif; ?>
                            </div>
                            <div class="flex items-center gap-3 text-xs text-slate-500">
                                <span><i class="fas <?php echo htmlspecialchars($btn['button_icon']); ?> mr-1"></i><?php echo htmlspecialchars($btn['button_icon']); ?></span>
                                <span><i class="fas fa-link mr-1"></i><?php echo htmlspecialchars($btn['button_url']); ?></span>
                                <span><i class="fas fa-sort mr-1"></i>排序: <?php echo $btn['sort_order']; ?></span>
                            </div>
                        </div>
                        <div class="flex items-center gap-1">
                            <button @click="editingCta = editingCta === <?php echo $btn['id']; ?> ? null : <?php echo $btn['id']; ?>" class="w-9 h-9 rounded-lg bg-blue-500/10 text-blue-400 hover:bg-blue-500/20 flex items-center justify-center transition-all text-sm">
                                <i class="fas fa-edit"></i>
                            </button>
                            <form method="POST" class="inline">
                                <input type="hidden" name="action" value="toggle_cta_button">
                                <input type="hidden" name="button_id" value="<?php echo $btn['id']; ?>">
                                <input type="hidden" name="_redirect_tab" value="hp_hero">
                                <button type="submit" class="w-9 h-9 rounded-lg <?php echo $btn['is_active'] ? 'bg-emerald-500/20 text-emerald-400' : 'bg-slate-700 text-slate-500'; ?> hover:opacity-80 flex items-center justify-center transition-all text-sm">
                                    <i class="fas fa-<?php echo $btn['is_active'] ? 'eye' : 'eye-slash'; ?>"></i>
                                </button>
                            </form>
                            <form method="POST" class="inline" onsubmit="return confirm('確定刪除此按鈕？');">
                                <input type="hidden" name="action" value="delete_cta_button">
                                <input type="hidden" name="button_id" value="<?php echo $btn['id']; ?>">
                                <input type="hidden" name="_redirect_tab" value="hp_hero">
                                <button type="submit" class="w-9 h-9 rounded-lg bg-red-500/10 text-red-400 hover:bg-red-500/20 flex items-center justify-center transition-all text-sm">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                    
                    <!-- 編輯表單 -->
                    <div x-show="editingCta === <?php echo $btn['id']; ?>" x-collapse class="mt-3 p-4 rounded-xl bg-slate-900/50 border border-blue-500/20">
                        <form method="POST" class="space-y-3">
                            <input type="hidden" name="action" value="update_cta_button">
                            <input type="hidden" name="button_id" value="<?php echo $btn['id']; ?>">
                            <input type="hidden" name="_redirect_tab" value="hp_hero">
                            <div class="grid md:grid-cols-2 gap-3">
                                <div>
                                    <label class="text-xs text-slate-400 block mb-1">按鈕文字</label>
                                    <input type="text" name="button_text" value="<?php echo htmlspecialchars($btn['button_text']); ?>" required class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm">
                                </div>
                                <div>
                                    <label class="text-xs text-slate-400 block mb-1">連結網址</label>
                                    <input type="text" name="button_url" value="<?php echo htmlspecialchars($btn['button_url']); ?>" required class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm">
                                </div>
                                <div>
                                    <label class="text-xs text-slate-400 block mb-1">按鈕樣式</label>
                                    <select name="button_style" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm">
                                        <option value="primary" <?php echo $btn['button_style'] === 'primary' ? 'selected' : ''; ?>>主要（綠色）</option>
                                        <option value="secondary" <?php echo $btn['button_style'] === 'secondary' ? 'selected' : ''; ?>>次要（灰色）</option>
                                        <option value="outline" <?php echo $btn['button_style'] === 'outline' ? 'selected' : ''; ?>>外框</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="text-xs text-slate-400 block mb-1">圖示</label>
                                    <input type="text" name="button_icon" value="<?php echo htmlspecialchars($btn['button_icon']); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="fa-arrow-right">
                                </div>
                                <div>
                                    <label class="text-xs text-slate-400 block mb-1">排序</label>
                                    <input type="number" name="sort_order" value="<?php echo $btn['sort_order']; ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm">
                                </div>
                            </div>
                            <div class="flex gap-2">
                                <button type="submit" class="px-4 py-2 rounded-lg bg-blue-500/20 text-blue-400 hover:bg-blue-500/30 text-sm font-bold">
                                    <i class="fas fa-save mr-1"></i>儲存
                                </button>
                                <button type="button" @click="editingCta = null" class="px-4 py-2 rounded-lg bg-slate-700 text-slate-300 hover:bg-slate-600 text-sm">
                                    取消
                                </button>
                            </div>
                        </form>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <form method="POST" enctype="multipart/form-data" class="space-y-6">
            <input type="hidden" name="action" value="update_homepage_settings">

            <!-- ❸ 浮動卡片 (可收合) -->
            <div class="glass-card rounded-2xl overflow-hidden">
                <button type="button" @click="showCards = !showCards" class="w-full flex items-center justify-between gap-3 px-6 py-4 border-b border-white/5 bg-purple-500/5 hover:bg-purple-500/10 transition-colors cursor-pointer">
                    <div class="flex items-center gap-3">
                        <div class="w-8 h-8 rounded-lg bg-purple-500/20 text-purple-400 flex items-center justify-center text-sm font-black">3</div>
                        <div class="text-left">
                            <h3 class="text-white font-bold text-sm">右側浮動卡片</h3>
                            <p class="text-slate-500 text-xs">桌面版右側的三張裝飾小卡片（進階設定）</p>
                        </div>
                    </div>
                    <i class="fas fa-chevron-down text-slate-500 text-xs transition-transform" :class="showCards && 'rotate-180'"></i>
                </button>
                <div x-show="showCards" x-collapse class="p-6">
                    <div class="grid md:grid-cols-3 gap-4">
                        <?php
                        $cards_config = [
                            ['num' => 1, 'color' => 'emerald', 'icon' => 'fa-certificate', 'fields' => [
                                ['key' => 'hero_card1_title', 'label' => '標題', 'ph' => '政府認證'],
                                ['key' => 'hero_card1_desc', 'label' => '說明', 'ph' => '合格立案'],
                            ]],
                            ['num' => 2, 'color' => 'blue', 'icon' => 'fa-map-marker-alt', 'fields' => [
                                ['key' => 'hero_card2_title', 'label' => '標題', 'ph' => '服務據點'],
                                ['key' => 'hero_card2_tags', 'label' => '標籤 (逗號分隔)', 'ph' => '台北,高雄,屏東'],
                            ]],
                            ['num' => 3, 'color' => 'amber', 'icon' => 'fa-users', 'fields' => [
                                ['key' => 'hero_card3_label', 'label' => '標題', 'ph' => '累積學員'],
                                ['key' => 'hero_card3_value', 'label' => '數字', 'ph' => '500+'],
                                ['key' => 'hero_card3_note', 'label' => '備註', 'ph' => '持續增加中'],
                            ]],
                        ];
                        foreach ($cards_config as $card): ?>
                        <div class="p-4 rounded-xl bg-<?php echo $card['color']; ?>-500/5 border border-<?php echo $card['color']; ?>-500/10 space-y-3">
                            <div class="flex items-center gap-2 text-<?php echo $card['color']; ?>-400 text-xs font-bold">
                                <i class="fas <?php echo $card['icon']; ?>"></i>卡片 <?php echo $card['num']; ?>
                            </div>
                            <?php foreach ($card['fields'] as $f): ?>
                            <div>
                                <label class="text-[11px] text-slate-400 block mb-1"><?php echo $f['label']; ?></label>
                                <input type="text" name="ss_<?php echo $f['key']; ?>" value="<?php echo htmlspecialchars(ss($f['key'])); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="<?php echo $f['ph']; ?>">
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- 儲存按鈕 -->
            <div class="sticky bottom-4 z-10">
                <button type="submit" class="w-full btn btn-primary py-3 rounded-xl text-base font-bold shadow-lg shadow-emerald-500/20">
                    <i class="fas fa-save mr-2"></i>儲存主視覺與數據設定
                </button>
            </div>
        </form>

        <!-- ❹ 9 宮格自訂項目管理 -->
        <div class="glass-card rounded-2xl overflow-hidden" x-data="{ showAddGrid: false, editingGrid: null }">
            <div class="flex items-center justify-between gap-3 px-6 py-4 border-b border-white/5 bg-indigo-500/5">
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-lg bg-indigo-500/20 text-indigo-400 flex items-center justify-center text-sm font-black">4</div>
                    <div>
                        <h3 class="text-white font-bold text-sm">9 宮格自訂項目</h3>
                        <p class="text-slate-500 text-xs">桌面版右側 9 宮格中的自訂內容（位置 0-8）</p>
                    </div>
                </div>
                <button type="button" @click="showAddGrid = !showAddGrid" class="px-4 py-2 rounded-lg bg-indigo-500/20 text-indigo-400 hover:bg-indigo-500/30 text-sm font-bold transition-all">
                    <i class="fas fa-plus mr-1"></i>新增項目
                </button>
            </div>

            <!-- 新增表單 -->
            <div x-show="showAddGrid" x-collapse class="border-b border-white/5">
                <form method="POST" class="p-6 space-y-4 bg-slate-900/30">
                    <input type="hidden" name="action" value="add_grid_item">
                    <input type="hidden" name="_redirect_tab" value="hp_hero">
                    <div class="grid md:grid-cols-2 gap-4">
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5 font-medium">標題 *</label>
                            <input type="text" name="title" required class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="例如：最新活動">
                        </div>
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5 font-medium">說明文字</label>
                            <input type="text" name="description" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="簡短描述">
                        </div>
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5 font-medium">圖示</label>
                            <select name="icon" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm">
                                <option value="fa-star">⭐ 星星</option>
                                <option value="fa-trophy">🏆 獎盃</option>
                                <option value="fa-calendar">📅 行事曆</option>
                                <option value="fa-bell">🔔 鈴鐺</option>
                                <option value="fa-fire">🔥 火焰</option>
                                <option value="fa-heart">❤️ 愛心</option>
                                <option value="fa-gift">🎁 禮物</option>
                                <option value="fa-bullhorn">📢 喇叭</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5 font-medium">顏色</label>
                            <select name="color" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm">
                                <option value="blue">🔵 藍色</option>
                                <option value="emerald">🟢 綠色</option>
                                <option value="purple">🟣 紫色</option>
                                <option value="amber">🟡 琥珀</option>
                                <option value="pink">🩷 粉紅</option>
                                <option value="orange">🟠 橘色</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5 font-medium">連結網址</label>
                            <input type="text" name="link_url" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="選填">
                        </div>
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5 font-medium">位置 (0-8) *</label>
                            <input type="number" name="grid_position" min="0" max="8" required class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="0">
                            <p class="text-[11px] text-slate-600 mt-1">0=左上, 8=右下</p>
                        </div>
                    </div>
                    <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-500/20 text-indigo-400 hover:bg-indigo-500/30 text-sm font-bold">
                        <i class="fas fa-plus mr-1"></i>新增
                    </button>
                </form>
            </div>

            <!-- 項目列表 -->
            <div class="p-6">
                <?php if (empty($grid_items)): ?>
                <div class="text-center py-8 text-slate-500">
                    <i class="fas fa-th text-3xl mb-2"></i>
                    <p class="text-sm">尚無 9 宮格項目</p>
                </div>
                <?php else: ?>
                <div class="space-y-3">
                    <?php foreach ($grid_items as $item): ?>
                    <div class="flex items-center gap-3 p-4 rounded-xl bg-slate-800/30 border border-white/5 hover:border-indigo-500/20 transition-all">
                        <div class="w-10 h-10 rounded-lg bg-<?php echo htmlspecialchars($item['color'] ?? 'blue'); ?>-500/20 text-<?php echo htmlspecialchars($item['color'] ?? 'blue'); ?>-400 flex items-center justify-center flex-shrink-0">
                            <i class="fas <?php echo htmlspecialchars($item['icon'] ?? 'fa-star'); ?> text-sm"></i>
                        </div>
                        <div class="flex-1">
                            <div class="flex items-center gap-2 mb-1">
                                <span class="text-white font-bold text-sm"><?php echo htmlspecialchars($item['title']); ?></span>
                                <span class="text-xs px-2 py-0.5 rounded bg-slate-700 text-slate-400">位置 <?php echo $item['grid_position']; ?></span>
                            </div>
                            <p class="text-slate-400 text-xs"><?php echo htmlspecialchars($item['description'] ?? ''); ?></p>
                        </div>
                        <div class="flex items-center gap-1">
                            <button @click="editingGrid = editingGrid === <?php echo $item['id']; ?> ? null : <?php echo $item['id']; ?>" class="w-9 h-9 rounded-lg bg-indigo-500/10 text-indigo-400 hover:bg-indigo-500/20 flex items-center justify-center transition-all text-sm">
                                <i class="fas fa-edit"></i>
                            </button>
                            <form method="POST" class="inline">
                                <input type="hidden" name="action" value="toggle_grid_item">
                                <input type="hidden" name="item_id" value="<?php echo $item['id']; ?>">
                                <input type="hidden" name="_redirect_tab" value="hp_hero">
                                <button type="submit" class="w-9 h-9 rounded-lg <?php echo $item['is_active'] ? 'bg-emerald-500/20 text-emerald-400' : 'bg-slate-700 text-slate-500'; ?> hover:opacity-80 flex items-center justify-center transition-all text-sm">
                                    <i class="fas <?php echo $item['is_active'] ? 'fa-eye' : 'fa-eye-slash'; ?>"></i>
                                </button>
                            </form>
                            <form method="POST" class="inline" onsubmit="return confirm('確定刪除此項目？');">
                                <input type="hidden" name="action" value="delete_grid_item">
                                <input type="hidden" name="item_id" value="<?php echo $item['id']; ?>">
                                <input type="hidden" name="_redirect_tab" value="hp_hero">
                                <button type="submit" class="w-9 h-9 rounded-lg bg-red-500/10 text-red-400 hover:bg-red-500/20 flex items-center justify-center transition-all text-sm">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                    
                    <!-- 編輯表單 -->
                    <div x-show="editingGrid === <?php echo $item['id']; ?>" x-collapse class="mt-3 p-4 rounded-xl bg-slate-900/50 border border-indigo-500/20">
                        <form method="POST" class="space-y-3">
                            <input type="hidden" name="action" value="update_grid_item">
                            <input type="hidden" name="item_id" value="<?php echo $item['id']; ?>">
                            <input type="hidden" name="_redirect_tab" value="hp_hero">
                            <div class="grid md:grid-cols-2 gap-3">
                                <div>
                                    <label class="text-xs text-slate-400 block mb-1">標題</label>
                                    <input type="text" name="title" value="<?php echo htmlspecialchars($item['title']); ?>" required class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm">
                                </div>
                                <div>
                                    <label class="text-xs text-slate-400 block mb-1">說明文字</label>
                                    <input type="text" name="description" value="<?php echo htmlspecialchars($item['description'] ?? ''); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm">
                                </div>
                                <div>
                                    <label class="text-xs text-slate-400 block mb-1">圖示</label>
                                    <select name="icon" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm">
                                        <option value="fa-star" <?php echo $item['icon'] === 'fa-star' ? 'selected' : ''; ?>>⭐ 星星</option>
                                        <option value="fa-trophy" <?php echo $item['icon'] === 'fa-trophy' ? 'selected' : ''; ?>>🏆 獎盃</option>
                                        <option value="fa-calendar" <?php echo $item['icon'] === 'fa-calendar' ? 'selected' : ''; ?>>📅 行事曆</option>
                                        <option value="fa-bell" <?php echo $item['icon'] === 'fa-bell' ? 'selected' : ''; ?>>🔔 鈴鐺</option>
                                        <option value="fa-fire" <?php echo $item['icon'] === 'fa-fire' ? 'selected' : ''; ?>>🔥 火焰</option>
                                        <option value="fa-heart" <?php echo $item['icon'] === 'fa-heart' ? 'selected' : ''; ?>>❤️ 愛心</option>
                                        <option value="fa-gift" <?php echo $item['icon'] === 'fa-gift' ? 'selected' : ''; ?>>🎁 禮物</option>
                                        <option value="fa-bullhorn" <?php echo $item['icon'] === 'fa-bullhorn' ? 'selected' : ''; ?>>📢 喇叭</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="text-xs text-slate-400 block mb-1">顏色</label>
                                    <select name="color" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm">
                                        <option value="blue" <?php echo $item['color'] === 'blue' ? 'selected' : ''; ?>>🔵 藍色</option>
                                        <option value="emerald" <?php echo $item['color'] === 'emerald' ? 'selected' : ''; ?>>🟢 綠色</option>
                                        <option value="purple" <?php echo $item['color'] === 'purple' ? 'selected' : ''; ?>>🟣 紫色</option>
                                        <option value="amber" <?php echo $item['color'] === 'amber' ? 'selected' : ''; ?>>🟡 琥珀</option>
                                        <option value="pink" <?php echo $item['color'] === 'pink' ? 'selected' : ''; ?>>🩷 粉紅</option>
                                        <option value="orange" <?php echo $item['color'] === 'orange' ? 'selected' : ''; ?>>🟠 橘色</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="text-xs text-slate-400 block mb-1">連結網址</label>
                                    <input type="text" name="link_url" value="<?php echo htmlspecialchars($item['link_url'] ?? ''); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm">
                                </div>
                                <div>
                                    <label class="text-xs text-slate-400 block mb-1">位置 (0-8)</label>
                                    <input type="number" name="grid_position" min="0" max="8" value="<?php echo $item['grid_position']; ?>" required class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm">
                                </div>
                            </div>
                            <div class="flex gap-2">
                                <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-500/20 text-indigo-400 hover:bg-indigo-500/30 text-sm font-bold">
                                    <i class="fas fa-save mr-1"></i>儲存
                                </button>
                                <button type="button" @click="editingGrid = null" class="px-4 py-2 rounded-lg bg-slate-700 text-slate-300 hover:bg-slate-600 text-sm">
                                    取消
                                </button>
                            </div>
                        </form>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php endif; ?>

    <?php if ($tab === 'hp_enroll'): ?>
    <div class="space-y-8">
        <!-- 頁面位置示意 -->
        <div class="rounded-2xl overflow-hidden border border-white/5">
            <div class="bg-gradient-to-r from-indigo-500/10 via-purple-500/5 to-transparent p-5 flex items-center gap-4">
                <div class="w-12 h-12 rounded-xl bg-indigo-500/20 flex items-center justify-center flex-shrink-0">
                    <i class="fas fa-route text-indigo-400 text-xl"></i>
                </div>
                <div>
                    <h3 class="text-white font-bold text-sm">對應首頁位置：報名流程區 + 底部綠色橫幅</h3>
                    <p class="text-slate-400 text-xs mt-0.5">引導學員了解「如何開始」三步驟，以及底部的招生行動呼籲區塊</p>
                </div>
            </div>
        </div>

        <form method="POST" class="space-y-6">
            <input type="hidden" name="action" value="update_homepage_settings">

            <!-- 區塊標題 -->
            <div class="glass-card rounded-2xl overflow-hidden">
                <div class="flex items-center gap-3 px-6 py-4 border-b border-white/5 bg-indigo-500/5">
                    <div class="w-8 h-8 rounded-lg bg-indigo-500/20 text-indigo-400 flex items-center justify-center flex-shrink-0">
                        <i class="fas fa-heading text-sm"></i>
                    </div>
                    <div>
                        <h3 class="text-white font-bold text-sm">區塊標題</h3>
                        <p class="text-slate-500 text-xs">「如何開始」區域最上方的標題文字</p>
                    </div>
                </div>
                <div class="p-6">
                    <div class="grid md:grid-cols-3 gap-4">
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5 font-medium"><i class="fas fa-tag text-indigo-500/50 mr-1"></i>徽章文字</label>
                            <input type="text" name="ss_steps_badge" value="<?php echo htmlspecialchars(ss('steps_badge')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="如何開始">
                        </div>
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5 font-medium"><i class="fas fa-heading text-indigo-500/50 mr-1"></i>大標題</label>
                            <input type="text" name="ss_steps_title" value="<?php echo htmlspecialchars(ss('steps_title')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="簡單三步驟，開始你的網球之旅">
                        </div>
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5 font-medium"><i class="fas fa-font text-indigo-500/50 mr-1"></i>副標題</label>
                            <input type="text" name="ss_steps_subtitle" value="<?php echo htmlspecialchars(ss('steps_subtitle')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="從零開始也沒問題">
                        </div>
                    </div>
                </div>
            </div>

            <!-- 三步驟 -->
            <div class="glass-card rounded-2xl overflow-hidden">
                <div class="flex items-center gap-3 px-6 py-4 border-b border-white/5 bg-indigo-500/5">
                    <div class="w-8 h-8 rounded-lg bg-indigo-500/20 text-indigo-400 flex items-center justify-center flex-shrink-0">
                        <i class="fas fa-list-ol text-sm"></i>
                    </div>
                    <div>
                        <h3 class="text-white font-bold text-sm">報名三步驟</h3>
                        <p class="text-slate-500 text-xs">每個步驟有標題、說明，可選擇加上連結按鈕</p>
                    </div>
                </div>
                <div class="p-6 space-y-4">
                    <?php
                    $step_colors = ['1'=>'emerald','2'=>'blue','3'=>'purple'];
                    $step_icons = ['1'=>'fa-phone-alt','2'=>'fa-calendar-check','3'=>'fa-tennis-ball'];
                    for ($sti = 1; $sti <= 3; $sti++):
                        $stc = $step_colors[$sti];
                    ?>
                    <div class="rounded-xl border border-<?php echo $stc; ?>-500/10 overflow-hidden">
                        <div class="flex items-center gap-3 px-4 py-3 bg-<?php echo $stc; ?>-500/5">
                            <div class="w-8 h-8 rounded-full bg-<?php echo $stc; ?>-500/20 text-<?php echo $stc; ?>-400 flex items-center justify-center text-sm font-black"><?php echo $sti; ?></div>
                            <span class="text-<?php echo $stc; ?>-400 font-bold text-sm">步驟 <?php echo $sti; ?></span>
                        </div>
                        <div class="p-4 space-y-3">
                            <div class="grid md:grid-cols-2 gap-3">
                                <div>
                                    <label class="text-xs text-slate-400 block mb-1"><i class="fas fa-heading text-<?php echo $stc; ?>-500/40 mr-1"></i>標題</label>
                                    <input type="text" name="ss_step_<?php echo $sti; ?>_title" value="<?php echo htmlspecialchars(ss("step_{$sti}_title")); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="步驟名稱">
                                </div>
                                <div>
                                    <label class="text-xs text-slate-400 block mb-1"><i class="fas fa-align-left text-<?php echo $stc; ?>-500/40 mr-1"></i>說明</label>
                                    <input type="text" name="ss_step_<?php echo $sti; ?>_desc" value="<?php echo htmlspecialchars(ss("step_{$sti}_desc")); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="步驟說明文字">
                                </div>
                            </div>
                            <div class="grid md:grid-cols-3 gap-3">
                                <div>
                                    <label class="text-xs text-slate-400 block mb-1"><i class="fas fa-link text-slate-600 mr-1"></i>連結文字 <span class="text-slate-600">選填</span></label>
                                    <input type="text" name="ss_step_<?php echo $sti; ?>_link_text" value="<?php echo htmlspecialchars(ss("step_{$sti}_link_text")); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="查看課程">
                                </div>
                                <div>
                                    <label class="text-xs text-slate-400 block mb-1"><i class="fas fa-external-link-alt text-slate-600 mr-1"></i>連結網址 <span class="text-slate-600">選填</span></label>
                                    <input type="text" name="ss_step_<?php echo $sti; ?>_link_url" value="<?php echo htmlspecialchars(ss("step_{$sti}_link_url")); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="https://...">
                                </div>
                                <div>
                                    <label class="text-xs text-slate-400 block mb-1"><i class="fas fa-comment-dots text-slate-600 mr-1"></i>無連結時備註</label>
                                    <input type="text" name="ss_step_<?php echo $sti; ?>_note" value="<?php echo htmlspecialchars(ss("step_{$sti}_note")); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="即將開放">
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
            </div>

            <!-- CTA 招生橫幅 -->
            <div class="glass-card rounded-2xl overflow-hidden">
                <div class="flex items-center gap-3 px-6 py-4 border-b border-white/5 bg-gradient-to-r from-emerald-500/10 to-teal-500/5">
                    <div class="w-8 h-8 rounded-lg bg-emerald-500/20 text-emerald-400 flex items-center justify-center flex-shrink-0">
                        <i class="fas fa-bullhorn text-sm"></i>
                    </div>
                    <div>
                        <h3 class="text-white font-bold text-sm">行動呼籲橫幅</h3>
                        <p class="text-slate-500 text-xs">首頁底部的綠色招生大橫幅，吸引學員報名</p>
                    </div>
                </div>
                <div class="p-6 space-y-4">
                    <div class="grid md:grid-cols-2 gap-4">
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5 font-medium"><i class="fas fa-tag text-emerald-500/50 mr-1"></i>徽章文字</label>
                            <input type="text" name="ss_cta_badge" value="<?php echo htmlspecialchars(ss('cta_badge')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="現正招生中">
                        </div>
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5 font-medium"><i class="fas fa-phone text-emerald-500/50 mr-1"></i>電話號碼</label>
                            <input type="text" name="ss_cta_phone" value="<?php echo htmlspecialchars(ss('cta_phone')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="0981-881-799">
                        </div>
                    </div>
                    <div>
                        <label class="text-xs text-slate-400 block mb-1.5 font-medium"><i class="fas fa-heading text-emerald-500/50 mr-1"></i>大標題</label>
                        <input type="text" name="ss_cta_title" value="<?php echo htmlspecialchars(ss('cta_title')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm font-bold" placeholder="準備好開始你的網球之旅了嗎？">
                    </div>
                    <div>
                        <label class="text-xs text-slate-400 block mb-1.5 font-medium"><i class="fas fa-align-left text-emerald-500/50 mr-1"></i>說明文字</label>
                        <input type="text" name="ss_cta_desc" value="<?php echo htmlspecialchars(ss('cta_desc')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="專業教練團隊，從零開始也沒問題">
                    </div>
                    <div class="grid md:grid-cols-2 gap-4">
                        <div class="p-4 rounded-xl bg-emerald-500/5 border border-emerald-500/10 space-y-3">
                            <div class="flex items-center gap-2 text-emerald-400 text-xs font-bold"><i class="fas fa-hand-pointer"></i>主按鈕</div>
                            <div>
                                <label class="text-xs text-slate-400 block mb-1">按鈕文字</label>
                                <input type="text" name="ss_cta_btn_text" value="<?php echo htmlspecialchars(ss('cta_btn_text')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="立即報名">
                            </div>
                            <div>
                                <label class="text-xs text-slate-400 block mb-1">按鈕連結</label>
                                <input type="url" name="ss_cta_btn_url" value="<?php echo htmlspecialchars(ss('cta_btn_url')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="https://...">
                            </div>
                        </div>
                        <div class="p-4 rounded-xl bg-slate-500/5 border border-slate-500/10 space-y-3">
                            <div class="flex items-center gap-2 text-slate-400 text-xs font-bold"><i class="fas fa-check-circle"></i>特色標籤</div>
                            <div>
                                <label class="text-xs text-slate-400 block mb-1">標籤內容（逗號分隔）</label>
                                <input type="text" name="ss_cta_features" value="<?php echo htmlspecialchars(ss('cta_features')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="免費諮詢,專業師資,彈性時間,多點服務">
                                <p class="text-[11px] text-slate-600 mt-1">底部打勾的小標籤，用逗號分隔</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 儲存按鈕 -->
            <div class="sticky bottom-4 z-10">
                <button type="submit" class="w-full btn btn-primary py-3 rounded-xl text-base font-bold shadow-lg shadow-emerald-500/20">
                    <i class="fas fa-save mr-2"></i>儲存招生資訊設定
                </button>
            </div>
        </form>
    </div>

    <?php endif; ?>

    <?php if ($tab === 'hp_info'): ?>
    <div class="space-y-8">
        <!-- 頁面位置示意 -->
        <div class="rounded-2xl overflow-hidden border border-white/5">
            <div class="bg-gradient-to-r from-cyan-500/10 via-blue-500/5 to-transparent p-5 flex items-center gap-4">
                <div class="w-12 h-12 rounded-xl bg-cyan-500/20 flex items-center justify-center flex-shrink-0">
                    <i class="fas fa-address-card text-cyan-400 text-xl"></i>
                </div>
                <div>
                    <h3 class="text-white font-bold text-sm">對應首頁位置：聯絡區、教練區、服務區的標題文字</h3>
                    <p class="text-slate-400 text-xs mt-0.5">管理首頁各區塊的標題、副標題以及聯絡方式</p>
                </div>
            </div>
        </div>

        <form method="POST" class="space-y-6">
            <input type="hidden" name="action" value="update_homepage_settings">

            <!-- 聯絡我們 -->
            <div class="glass-card rounded-2xl overflow-hidden">
                <div class="flex items-center gap-3 px-6 py-4 border-b border-white/5 bg-cyan-500/5">
                    <div class="w-8 h-8 rounded-lg bg-cyan-500/20 text-cyan-400 flex items-center justify-center flex-shrink-0">
                        <i class="fas fa-phone-alt text-sm"></i>
                    </div>
                    <div>
                        <h3 class="text-white font-bold text-sm">聯絡我們區塊</h3>
                        <p class="text-slate-500 text-xs">首頁「聯絡我們」區塊的標題與聯絡方式</p>
                    </div>
                </div>
                <div class="p-6 space-y-4">
                    <div class="grid md:grid-cols-3 gap-4">
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5 font-medium"><i class="fas fa-tag text-cyan-500/50 mr-1"></i>徽章文字</label>
                            <input type="text" name="ss_contact_badge" value="<?php echo htmlspecialchars(ss('contact_badge')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="聯絡我們">
                        </div>
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5 font-medium"><i class="fas fa-heading text-cyan-500/50 mr-1"></i>大標題</label>
                            <input type="text" name="ss_contact_title" value="<?php echo htmlspecialchars(ss('contact_title')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="立即與我們聯繫">
                        </div>
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5 font-medium"><i class="fas fa-font text-cyan-500/50 mr-1"></i>副標題</label>
                            <input type="text" name="ss_contact_subtitle" value="<?php echo htmlspecialchars(ss('contact_subtitle')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="歡迎來電或來信">
                        </div>
                    </div>
                    <div class="grid md:grid-cols-2 lg:grid-cols-4 gap-3">
                        <div class="p-3 rounded-xl bg-slate-900/30 border border-white/5 space-y-1.5">
                            <label class="text-[11px] text-slate-500 block font-medium"><i class="fas fa-phone text-cyan-500/40 mr-1"></i>電話</label>
                            <input type="text" name="ss_contact_phone" value="<?php echo htmlspecialchars(ss('contact_phone')); ?>" class="bg-transparent w-full text-sm text-white px-0 py-0 border-0 focus:ring-0" placeholder="0981-881-799">
                        </div>
                        <div class="p-3 rounded-xl bg-slate-900/30 border border-white/5 space-y-1.5">
                            <label class="text-[11px] text-slate-500 block font-medium"><i class="fas fa-envelope text-cyan-500/40 mr-1"></i>Email</label>
                            <input type="email" name="ss_contact_email" value="<?php echo htmlspecialchars(ss('contact_email')); ?>" class="bg-transparent w-full text-sm text-white px-0 py-0 border-0 focus:ring-0" placeholder="info@example.com">
                        </div>
                        <div class="p-3 rounded-xl bg-slate-900/30 border border-white/5 space-y-1.5">
                            <label class="text-[11px] text-slate-500 block font-medium"><i class="fas fa-globe text-cyan-500/40 mr-1"></i>官網網址</label>
                            <input type="url" name="ss_contact_website" value="<?php echo htmlspecialchars(ss('contact_website')); ?>" class="bg-transparent w-full text-sm text-white px-0 py-0 border-0 focus:ring-0" placeholder="https://...">
                        </div>
                        <div class="p-3 rounded-xl bg-slate-900/30 border border-white/5 space-y-1.5">
                            <label class="text-[11px] text-slate-500 block font-medium"><i class="fas fa-link text-cyan-500/40 mr-1"></i>官網顯示名稱</label>
                            <input type="text" name="ss_contact_website_label" value="<?php echo htmlspecialchars(ss('contact_website_label')); ?>" class="bg-transparent w-full text-sm text-white px-0 py-0 border-0 focus:ring-0" placeholder="windtennis.com">
                        </div>
                    </div>
                    <div>
                        <label class="text-xs text-slate-400 block mb-1.5 font-medium"><i class="fas fa-map-marker-alt text-cyan-500/50 mr-1"></i>總部地址</label>
                        <input type="text" name="ss_contact_address" value="<?php echo htmlspecialchars(ss('contact_address')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="台北市信義區...">
                    </div>
                </div>
            </div>

            <!-- 教練團隊區 -->
            <div class="glass-card rounded-2xl overflow-hidden">
                <div class="flex items-center gap-3 px-6 py-4 border-b border-white/5 bg-purple-500/5">
                    <div class="w-8 h-8 rounded-lg bg-purple-500/20 text-purple-400 flex items-center justify-center flex-shrink-0">
                        <i class="fas fa-user-friends text-sm"></i>
                    </div>
                    <div>
                        <h3 class="text-white font-bold text-sm">教練團隊區標題</h3>
                        <p class="text-slate-500 text-xs">教練卡片自動載入，這裡只控制標題與「查看全部」連結</p>
                    </div>
                </div>
                <div class="p-6 space-y-4">
                    <div class="grid md:grid-cols-2 gap-4">
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5 font-medium"><i class="fas fa-heading text-purple-500/50 mr-1"></i>大標題</label>
                            <input type="text" name="ss_coaches_title" value="<?php echo htmlspecialchars(ss('coaches_title')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="專業教練團隊">
                        </div>
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5 font-medium"><i class="fas fa-font text-purple-500/50 mr-1"></i>副標題</label>
                            <input type="text" name="ss_coaches_subtitle" value="<?php echo htmlspecialchars(ss('coaches_subtitle')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="經驗豐富的教學陣容">
                        </div>
                    </div>
                    <div class="p-4 rounded-xl bg-purple-500/5 border border-purple-500/10">
                        <div class="flex items-center gap-2 text-purple-400 text-xs font-bold mb-3"><i class="fas fa-external-link-alt"></i>「查看全部」按鈕（選填）</div>
                        <div class="grid md:grid-cols-2 gap-3">
                            <div>
                                <label class="text-xs text-slate-400 block mb-1">按鈕文字</label>
                                <input type="text" name="ss_coaches_link_text" value="<?php echo htmlspecialchars(ss('coaches_link_text')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="查看所有教練">
                            </div>
                            <div>
                                <label class="text-xs text-slate-400 block mb-1">連結網址 <span class="text-slate-600">留空不顯示</span></label>
                                <input type="url" name="ss_coaches_link_url" value="<?php echo htmlspecialchars(ss('coaches_link_url')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="https://...">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 服務介紹區 -->
            <div class="glass-card rounded-2xl overflow-hidden">
                <div class="flex items-center gap-3 px-6 py-4 border-b border-white/5 bg-teal-500/5">
                    <div class="w-8 h-8 rounded-lg bg-teal-500/20 text-teal-400 flex items-center justify-center flex-shrink-0">
                        <i class="fas fa-th-large text-sm"></i>
                    </div>
                    <div>
                        <h3 class="text-white font-bold text-sm">服務介紹區標題</h3>
                        <p class="text-slate-500 text-xs">服務卡片上方的區域標題文字</p>
                    </div>
                </div>
                <div class="p-6">
                    <div class="grid md:grid-cols-3 gap-4">
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5 font-medium"><i class="fas fa-tag text-teal-500/50 mr-1"></i>徽章文字</label>
                            <input type="text" name="ss_services_badge" value="<?php echo htmlspecialchars(ss('services_badge')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="我們的服務">
                        </div>
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5 font-medium"><i class="fas fa-heading text-teal-500/50 mr-1"></i>大標題</label>
                            <input type="text" name="ss_services_title" value="<?php echo htmlspecialchars(ss('services_title')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="專業教學服務">
                        </div>
                        <div>
                            <label class="text-xs text-slate-400 block mb-1.5 font-medium"><i class="fas fa-font text-teal-500/50 mr-1"></i>副標題</label>
                            <input type="text" name="ss_services_subtitle" value="<?php echo htmlspecialchars(ss('services_subtitle')); ?>" class="bg-slate-900/80 w-full rounded-lg border border-white/5 px-3 py-2 text-sm" placeholder="多元化課程選擇">
                        </div>
                    </div>
                </div>
            </div>

            <!-- 儲存按鈕 -->
            <div class="sticky bottom-4 z-10">
                <button type="submit" class="w-full btn btn-primary py-3 rounded-xl text-base font-bold shadow-lg shadow-emerald-500/20">
                    <i class="fas fa-save mr-2"></i>儲存聯絡與標題設定
                </button>
            </div>
        </form>
    </div>

    <?php endif; ?>
</div>

<script>
// 場地時間範圍驗證：結束時間必須晚於開始時間
document.addEventListener('DOMContentLoaded', function() {
    const venueForms = document.querySelectorAll('form[action=""][method="POST"]');
    venueForms.forEach(form => {
        const dayStart = form.querySelector('select[name="day_start"]');
        const dayEnd = form.querySelector('select[name="day_end"]');
        
        if (dayStart && dayEnd) {
            const validateTimes = () => {
                if (dayStart.value && dayEnd.value && dayStart.value >= dayEnd.value) {
                    dayEnd.setCustomValidity('結束時間必須晚於開始時間');
                    dayEnd.reportValidity();
                    return false;
                } else {
                    dayEnd.setCustomValidity('');
                    return true;
                }
            };
            
            dayStart.addEventListener('change', validateTimes);
            dayEnd.addEventListener('change', validateTimes);
            
            form.addEventListener('submit', function(e) {
                if (!validateTimes()) {
                    e.preventDefault();
                }
            });
        }
    });
});
</script>

<?php if ($tab === 'smtp'): 
    require_once __DIR__ . '/../smtp_config.php';
    $smtp_configured = defined('SMTP_HOST') && SMTP_HOST !== '';
    $smtp_items = [
        'SMTP_HOST' => ['label' => 'SMTP 主機', 'value' => defined('SMTP_HOST') ? SMTP_HOST : ''],
        'SMTP_PORT' => ['label' => 'SMTP 埠號', 'value' => defined('SMTP_PORT') ? SMTP_PORT : ''],
        'SMTP_USER' => ['label' => 'SMTP 帳號', 'value' => defined('SMTP_USER') ? SMTP_USER : ''],
        'SMTP_PASS' => ['label' => 'SMTP 密碼', 'value' => defined('SMTP_PASS') && SMTP_PASS ? str_repeat('•', 16) : ''],
        'SMTP_FROM_EMAIL' => ['label' => '寄件人 Email', 'value' => defined('SMTP_FROM_EMAIL') ? SMTP_FROM_EMAIL : ''],
        'SMTP_FROM_NAME' => ['label' => '寄件人名稱', 'value' => defined('SMTP_FROM_NAME') ? SMTP_FROM_NAME : ''],
    ];
?>
<div class="space-y-8">
    <!-- 目前設定狀態 -->
    <div class="glass-card p-8 max-w-2xl hover:border-purple-500/30 transition-colors">
        <h3 class="text-xl font-bold text-white mb-6 flex items-center gap-3 pb-4 border-b border-white/5">
            <i class="fas fa-server text-purple-400"></i> 目前 SMTP 設定
            <?php if ($smtp_configured): ?>
                <span class="ml-auto text-xs px-3 py-1 rounded-full bg-green-500/10 border border-green-500/20 text-green-400">已設定</span>
            <?php else: ?>
                <span class="ml-auto text-xs px-3 py-1 rounded-full bg-red-500/10 border border-red-500/20 text-red-400">未設定</span>
            <?php endif; ?>
        </h3>
        <div class="space-y-3">
            <?php foreach ($smtp_items as $key => $item): ?>
            <div class="flex items-start gap-4 p-3 bg-slate-800/50 rounded-lg">
                <span class="text-slate-400 font-mono text-sm w-40 shrink-0"><?php echo $item['label']; ?>：</span>
                <span class="font-mono text-sm break-all <?php echo $item['value'] ? 'text-white' : 'text-red-400'; ?>">
                    <?php echo $item['value'] ?: '(未設定)'; ?>
                </span>
            </div>
            <?php endforeach; ?>
        </div>
        <div class="mt-4 p-3 bg-slate-900/50 rounded-lg">
            <p class="text-xs text-slate-500"><i class="fas fa-file-code mr-1"></i> 設定檔位置：<code class="text-slate-300">smtp_config.php</code>（專案根目錄）</p>
            <p class="text-xs text-slate-500 mt-1"><i class="fas fa-edit mr-1"></i> 請直接編輯該檔案修改 SMTP 設定</p>
        </div>
    </div>
    
    <!-- 測試郵件 -->
    <div class="glass-card p-8 hover:border-emerald-500/30 transition-colors max-w-2xl">
        <h3 class="text-xl font-bold text-white mb-6 flex items-center gap-3 pb-4 border-b border-white/5">
            <i class="fas fa-paper-plane text-emerald-400"></i> 發送測試郵件
        </h3>
        <form method="POST" action="test_email.php" class="space-y-4">
            <div>
                <label class="block text-sm font-bold text-slate-400 mb-2 uppercase tracking-wide">收件人 Email</label>
                <input type="email" name="test_email" required 
                       class="bg-slate-900/50 border-slate-700 focus:border-emerald-500 text-sm"
                       placeholder="your@email.com">
            </div>
            <button type="submit" class="btn btn-primary px-6 py-3">
                <i class="fas fa-paper-plane mr-2"></i> 發送測試郵件
            </button>
        </form>
    </div>
    
    <!-- Gmail 設定說明 -->
    <div class="glass-card p-8 max-w-2xl border-l-4 border-l-amber-500/50">
        <h3 class="text-xl font-bold text-white mb-4 flex items-center gap-3">
            <i class="fas fa-info-circle text-amber-400"></i> Gmail SMTP 設定說明
        </h3>
        <div class="text-slate-400 space-y-3 text-sm">
            <p><strong class="text-white">步驟 1：</strong>開啟 Gmail 的兩步驟驗證</p>
            <p class="ml-4">前往 <a href="https://myaccount.google.com/security" target="_blank" class="text-accent hover:underline">Google 帳號安全性</a> → 啟用「兩步驟驗證」</p>
            
            <p class="mt-4"><strong class="text-white">步驟 2：</strong>建立應用程式密碼</p>
            <p class="ml-4">前往 <a href="https://myaccount.google.com/apppasswords" target="_blank" class="text-accent hover:underline">應用程式密碼</a> → 選擇「郵件」→ 產生 16 位密碼</p>
            
            <p class="mt-4"><strong class="text-white">步驟 3：</strong>編輯 <code class="text-purple-400">smtp_config.php</code></p>
            <div class="bg-slate-900 p-4 rounded-lg font-mono text-xs space-y-1 mt-2">
                <p>define('SMTP_HOST', '<span class="text-green-400">smtp.gmail.com</span>');</p>
                <p>define('SMTP_PORT', <span class="text-green-400">587</span>);</p>
                <p>define('SMTP_USER', '<span class="text-green-400">your-email@gmail.com</span>');</p>
                <p>define('SMTP_PASS', '<span class="text-green-400">xxxx xxxx xxxx xxxx</span>');</p>
            </div>
            
            <div class="mt-4 p-3 bg-amber-500/10 border border-amber-500/20 rounded-lg">
                <p class="text-amber-400 font-bold"><i class="fas fa-exclamation-triangle mr-1"></i> 注意</p>
                <p class="text-slate-400 mt-1">請勿使用一般 Gmail 登入密碼，必須使用「應用程式密碼」。</p>
                <p class="text-slate-400 mt-1">Gmail 每日免費額度約 500 封，一般網站足夠使用。</p>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require_once '../includes/admin_footer.php'; ?>
