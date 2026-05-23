-- =============================================
-- 風行網球教練預約系統 - 資料庫結構
-- 版本：2.0
-- 日期：2026-04-13
-- 說明：僅包含資料表結構與檢視表，不含資料
--       資料請匯入 seed_data.sql
-- =============================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";
START TRANSACTION;

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

-- =============================================
-- 資料表結構
-- =============================================

-- 1. 操作日誌
CREATE TABLE IF NOT EXISTS `activity_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `target_type` varchar(50) DEFAULT NULL,
  `target_id` int(11) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='操作日誌';

-- 2. 公告
CREATE TABLE IF NOT EXISTS `announcements` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL COMMENT '公告標題',
  `content` text NOT NULL COMMENT '公告內容',
  `banner_image` varchar(255) DEFAULT NULL COMMENT '橫幅圖片',
  `type` varchar(50) DEFAULT 'info' COMMENT '公告類型',
  `layout` enum('default','wide','banner') DEFAULT 'default' COMMENT '圖片版型',
  `is_active` tinyint(1) DEFAULT 1,
  `is_pinned_home` tinyint(1) DEFAULT 0 COMMENT '是否置頂於首頁',
  `start_date` date DEFAULT NULL,
  `start_time` time DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `end_time` time DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `pinned_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='前台公告';

-- 3. 公告類型
CREATE TABLE IF NOT EXISTS `announcement_types` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL COMMENT '類型名稱',
  `slug` varchar(50) NOT NULL COMMENT '類型代碼',
  `color` varchar(20) DEFAULT 'blue',
  `icon` varchar(50) DEFAULT 'fa-info-circle',
  `sort_order` int(11) DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='公告類型';

-- 4. 預約紀錄
CREATE TABLE IF NOT EXISTS `bookings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `schedule_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `credits_deducted` decimal(10,2) DEFAULT NULL COMMENT '預約時扣除的點數（用於精確退款）',
  `booked_at` datetime DEFAULT current_timestamp(),
  `confirmed_at` datetime DEFAULT NULL COMMENT '確認時間',
  `check_in_time` datetime DEFAULT NULL COMMENT '簽到時間',
  `check_out_time` datetime DEFAULT NULL COMMENT '簽退時間',
  `signature_img` varchar(255) DEFAULT NULL COMMENT '學員簽名',
  `class_photo_img` varchar(255) DEFAULT NULL COMMENT '上課照片',
  `status` enum('pending','reserved','confirmed','in_progress','completed','cancelled','rejected','noshow') NOT NULL DEFAULT 'pending',
  `cancel_reason` text DEFAULT NULL COMMENT '取消原因',
  `cancelled_by` enum('student','coach','admin') DEFAULT NULL COMMENT '取消方',
  `cancelled_by_user_id` int(11) DEFAULT NULL COMMENT '取消者用戶ID',
  `cancelled_at` datetime DEFAULT NULL COMMENT '取消時間',
  `student_feedback` text DEFAULT NULL COMMENT '學員回饋',
  `coach_note` text DEFAULT NULL COMMENT '教練備註',
  `admin_note` text DEFAULT NULL COMMENT '管理員備註',
  `completed_at` datetime DEFAULT NULL COMMENT '完成時間',
  PRIMARY KEY (`id`),
  KEY `schedule_id` (`schedule_id`),
  KEY `student_id` (`student_id`),
  KEY `idx_bookings_status_date` (`status`,`booked_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='預約與執行紀錄';

-- 5. 教練費用設定
CREATE TABLE IF NOT EXISTS `coach_pricing` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `coach_id` int(11) NOT NULL,
  `venue_id` int(11) DEFAULT NULL COMMENT '特定場地費用(NULL表示通用)',
  `price_per_session` decimal(10,2) NOT NULL COMMENT '每堂課費用',
  `coach_fee_percentage` decimal(5,2) DEFAULT 70.00 COMMENT '教練抽成比例',
  `effective_from` date DEFAULT NULL,
  `effective_to` date DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `coach_id` (`coach_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='教練費用設定';

-- 6. 教練資料
CREATE TABLE IF NOT EXISTS `coach_profiles` (
  `user_id` int(11) NOT NULL,
  `bio` text DEFAULT NULL COMMENT '簡介',
  `specialty` varchar(255) DEFAULT NULL COMMENT '專長領域',
  `achievements` text DEFAULT NULL COMMENT '歷年成就',
  `certifications` text DEFAULT NULL COMMENT '專業證照(文字)',
  `certification_images` text DEFAULT NULL COMMENT '專業證照圖片(JSON格式)',
  `coach_level` varchar(100) DEFAULT NULL COMMENT '教練等級（自由輸入）',
  `base_hourly_rate` decimal(10,2) DEFAULT 0.00 COMMENT '基本時薪(管理員設定)',
  `years_experience` int(11) DEFAULT 0 COMMENT '教學年資',
  `available_regions` varchar(255) DEFAULT NULL COMMENT '可授課區域(北/中/南)',
  `profile_image` varchar(255) DEFAULT NULL COMMENT '教練形象照',
  `is_featured` tinyint(1) DEFAULT 0 COMMENT '是否為精選教練',
  PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='教練延伸資訊';

-- 7. 常見問題
CREATE TABLE IF NOT EXISTS `faqs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `question` varchar(500) NOT NULL COMMENT '問題',
  `answer` text NOT NULL COMMENT '回答',
  `sort_order` int(11) DEFAULT 0,
  `is_pinned` tinyint(1) DEFAULT 0,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `pinned_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_pinned` (`is_pinned`,`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='常見問題';

-- 8. 首頁服務區塊
CREATE TABLE IF NOT EXISTS `homepage_blocks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(100) NOT NULL COMMENT '區塊標題',
  `description` text DEFAULT NULL COMMENT '區塊描述',
  `icon` varchar(50) DEFAULT 'fa-star' COMMENT 'Font Awesome 圖示',
  `color` varchar(20) DEFAULT 'green' COMMENT '色系',
  `link_url` varchar(255) DEFAULT NULL,
  `link_text` varchar(50) DEFAULT NULL,
  `sort_order` int(11) DEFAULT 0,
  `is_active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='首頁服務區塊';

-- 9. 首頁 CTA 按鈕
CREATE TABLE IF NOT EXISTS `homepage_cta_buttons` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `button_text` varchar(50) NOT NULL COMMENT '按鈕文字',
  `button_url` varchar(255) NOT NULL COMMENT '連結網址',
  `button_style` enum('primary','secondary','outline') DEFAULT 'primary',
  `button_icon` varchar(50) DEFAULT 'fa-arrow-right',
  `sort_order` int(11) DEFAULT 0,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='首頁 CTA 按鈕';

-- 10. 首頁網格項目
CREATE TABLE IF NOT EXISTS `homepage_grid_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(100) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `icon` varchar(50) DEFAULT 'fa-star',
  `color` varchar(20) DEFAULT 'blue',
  `link_url` varchar(255) DEFAULT NULL,
  `grid_position` int(11) DEFAULT 0 COMMENT '格子位置 (4-5 為中間兩格)',
  `is_active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='首頁 9 宮格自訂項目';

-- 11. 通知系統
CREATE TABLE IF NOT EXISTS `notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL COMMENT '接收通知的用戶ID',
  `type` varchar(50) NOT NULL DEFAULT 'system' COMMENT '通知類型',
  `title` varchar(255) NOT NULL COMMENT '通知標題',
  `message` text NOT NULL COMMENT '通知內容',
  `link` varchar(255) DEFAULT NULL COMMENT '點擊後導向的連結',
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_user_read` (`user_id`,`is_read`),
  KEY `idx_user_created` (`user_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='系統通知';

-- 12. 訂單
CREATE TABLE IF NOT EXISTS `orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `package_id` int(11) NOT NULL,
  `promotion_id` int(11) DEFAULT NULL COMMENT '使用的優惠',
  `original_amount` decimal(10,2) NOT NULL COMMENT '原價',
  `discount_amount` decimal(10,2) DEFAULT 0.00 COMMENT '折扣金額',
  `amount` decimal(10,2) NOT NULL COMMENT '實付金額',
  `credits_expire_at` datetime DEFAULT NULL COMMENT '點數到期日',
  `payment_status` enum('pending','paid','verified','cancelled') NOT NULL DEFAULT 'pending',
  `transfer_note` varchar(255) DEFAULT NULL COMMENT '匯款後五碼',
  `transfer_proof_img` varchar(255) DEFAULT NULL,
  `admin_note` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='購買訂單';

-- 13. 課程方案
CREATE TABLE IF NOT EXISTS `packages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `credit_amount` int(11) NOT NULL,
  `validity_days` int(11) DEFAULT NULL COMMENT '有效天數(NULL=永久)',
  `description` text DEFAULT NULL,
  `background_image` varchar(255) DEFAULT NULL COMMENT '背景圖片',
  `is_active` tinyint(1) DEFAULT 1,
  `sort_order` int(11) DEFAULT 0,
  `expire_at` datetime DEFAULT NULL COMMENT '方案下架時間',
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='點數方案';

-- 14. 促銷活動
CREATE TABLE IF NOT EXISTS `promotions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(100) NOT NULL COMMENT '優惠標題',
  `description` text DEFAULT NULL COMMENT '優惠說明',
  `discount_type` enum('percentage','fixed') DEFAULT 'percentage' COMMENT '折扣類型',
  `discount_value` decimal(10,2) NOT NULL COMMENT '折扣值',
  `min_purchase` decimal(10,2) DEFAULT 0.00 COMMENT '最低消費',
  `start_date` datetime NOT NULL COMMENT '開始時間',
  `end_date` datetime NOT NULL COMMENT '結束時間',
  `promo_code` varchar(50) DEFAULT NULL COMMENT '優惠碼',
  `usage_limit` int(11) DEFAULT NULL COMMENT '使用次數限制',
  `used_count` int(11) DEFAULT 0 COMMENT '已使用次數',
  `background_image` varchar(255) DEFAULT NULL COMMENT '優惠橫幅圖片',
  `image_position` varchar(30) DEFAULT 'center' COMMENT '圖片顯示位置',
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='限時優惠';

-- 15. 註冊來源
CREATE TABLE IF NOT EXISTS `referral_sources` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL COMMENT '來源名稱',
  `sort_order` int(11) DEFAULT 0,
  `is_active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='如何認識我們選項';

-- 16. 課程時段
CREATE TABLE IF NOT EXISTS `schedules` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `coach_id` int(11) NOT NULL,
  `venue_id` int(11) NOT NULL,
  `start_time` datetime NOT NULL,
  `end_time` datetime NOT NULL,
  `duration_hours` decimal(4,1) DEFAULT 1.0 COMMENT '課程時數(0.5-23)',
  `price_per_session` decimal(10,2) DEFAULT NULL COMMENT '該堂課程費用',
  `max_students` int(11) DEFAULT 1 COMMENT '最大學員數',
  `venue_fee` decimal(10,2) DEFAULT 0.00 COMMENT '場地費用',
  `light_fee` decimal(10,2) DEFAULT 0.00 COMMENT '燈光費用',
  `total_fee` decimal(10,2) DEFAULT 0.00 COMMENT '總費用',
  `status` enum('open','booked','completed','cancelled') NOT NULL DEFAULT 'open',
  `notes` text DEFAULT NULL COMMENT '課程備註',
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `coach_id` (`coach_id`),
  KEY `venue_id` (`venue_id`),
  KEY `idx_schedules_fees` (`venue_fee`,`light_fee`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='可預約時段';

-- 17. 網站設定
CREATE TABLE IF NOT EXISTS `site_settings` (
  `setting_key` varchar(50) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `setting_name` varchar(100) DEFAULT '' COMMENT '設定名稱',
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='系統全域設定';

-- 18. 客服工單
CREATE TABLE IF NOT EXISTS `support_tickets` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `category` enum('booking','payment','coach','technical','general') DEFAULT 'general',
  `subject` varchar(255) NOT NULL,
  `content` text NOT NULL,
  `status` enum('open','in_progress','resolved','closed') DEFAULT 'open',
  `admin_reply` text DEFAULT NULL,
  `replied_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='客服工單';

-- 19. 財務明細
CREATE TABLE IF NOT EXISTS `transactions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `booking_id` int(11) NOT NULL,
  `total_revenue` decimal(10,2) NOT NULL,
  `venue_cost` decimal(10,2) NOT NULL,
  `light_cost` decimal(10,2) NOT NULL DEFAULT 0.00,
  `coach_fee` decimal(10,2) NOT NULL,
  `company_profit` decimal(10,2) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `booking_id` (`booking_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='財務明細';

-- 20. 使用者
CREATE TABLE IF NOT EXISTS `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL COMMENT '帳號',
  `password` varchar(255) NOT NULL COMMENT '加密密碼',
  `name` varchar(50) NOT NULL COMMENT '真實姓名',
  `nickname` varchar(50) DEFAULT NULL COMMENT '暱稱',
  `name_en` varchar(100) DEFAULT NULL COMMENT '英文全名',
  `role` enum('student','coach','admin') NOT NULL DEFAULT 'student',
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL COMMENT '電話',
  `residence` varchar(100) DEFAULT NULL COMMENT '居住地',
  `birthday` date DEFAULT NULL COMMENT '生日',
  `id_last4` varchar(4) DEFAULT NULL COMMENT '身分證後4碼',
  `avatar` varchar(255) DEFAULT NULL COMMENT '大頭貼路徑',
  `credits` int(11) DEFAULT 0 COMMENT '點數餘額',
  `region` varchar(20) DEFAULT NULL COMMENT '所屬區域',
  `tennis_level_custom` varchar(100) DEFAULT NULL COMMENT '網球程度(自定義)',
  `highest_education` varchar(100) DEFAULT NULL COMMENT '最高學歷',
  `social_media` text DEFAULT NULL COMMENT '社群平台連結(JSON格式)',
  `bio` text DEFAULT NULL COMMENT '自我簡介',
  `health_status` text DEFAULT NULL COMMENT '健康狀況',
  `learning_goals` text DEFAULT NULL COMMENT '學習目標',
  `line_id` varchar(50) DEFAULT NULL COMMENT 'LINE ID',
  `referral_source` varchar(100) DEFAULT NULL COMMENT '如何認識我們',
  `admin_note` text DEFAULT NULL COMMENT '管理員備註',
  `verification_code` varchar(6) DEFAULT NULL COMMENT '2FA 驗證碼',
  `verification_expiry` datetime DEFAULT NULL COMMENT '驗證碼過期時間',
  `is_verified` tinyint(1) DEFAULT 0 COMMENT '信箱已驗證',
  `is_approved` tinyint(1) DEFAULT 1 COMMENT '是否已審核(教練需審核)',
  `is_active` tinyint(1) DEFAULT 1 COMMENT '帳號啟用狀態',
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='使用者主表';

-- 21. 場地
CREATE TABLE IF NOT EXISTS `venues` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `region` enum('north','central','south','east') DEFAULT 'north' COMMENT '區域',
  `name` varchar(100) NOT NULL COMMENT '場地名稱',
  `address` varchar(255) DEFAULT NULL COMMENT '地址',
  `hourly_rate` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '場地費用',
  `light_fee` decimal(10,2) DEFAULT 0.00 COMMENT '燈光費用',
  `description` text DEFAULT NULL COMMENT '場地描述',
  `image` varchar(255) DEFAULT NULL COMMENT '場地圖片',
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `refund_days_venue` int(11) DEFAULT 0,
  `refund_days_light` int(11) DEFAULT 0,
  `refund_days_peak` int(11) DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='場地資訊';

-- 22. 場地尖峰時段
CREATE TABLE IF NOT EXISTS `venue_peak_periods` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `venue_id` int(11) NOT NULL COMMENT '場地ID',
  `period_name` varchar(100) DEFAULT NULL COMMENT '時段名稱',
  `start_time` time NOT NULL COMMENT '開始時間',
  `end_time` time NOT NULL COMMENT '結束時間',
  `is_peak` tinyint(1) DEFAULT 1 COMMENT '1=尖峰, 0=離峰',
  `peak_surcharge` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '尖峰使用費',
  `sort_order` int(11) DEFAULT 0,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_venue_periods` (`venue_id`,`is_active`,`sort_order`),
  KEY `idx_venue_time` (`venue_id`,`start_time`,`end_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='場地尖峰/離峰時段費率';

-- 23. 場地時段費率
CREATE TABLE IF NOT EXISTS `venue_time_rates` (
  `venue_id` int(11) NOT NULL,
  `day_start` time DEFAULT '06:00:00' COMMENT '日間開始時間',
  `day_end` time DEFAULT '18:00:00' COMMENT '日間結束時間',
  `day_hourly_rate` decimal(10,2) DEFAULT 0.00 COMMENT '日間時薪',
  `day_light_fee` decimal(10,2) DEFAULT 0.00 COMMENT '日間燈光費',
  `night_hourly_rate` decimal(10,2) DEFAULT 0.00 COMMENT '夜間時薪',
  `night_light_fee` decimal(10,2) DEFAULT 0.00 COMMENT '夜間燈光費',
  PRIMARY KEY (`venue_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='場地時段費率';

-- 24. 補單扣款
CREATE TABLE IF NOT EXISTS `manual_charges` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `student_id` int(11) NOT NULL COMMENT '學生ID',
  `amount` decimal(10,2) NOT NULL COMMENT '扣款金額（點數）',
  `reason` varchar(255) NOT NULL COMMENT '扣款原因',
  `description` text DEFAULT NULL COMMENT '詳細說明',
  `created_by` int(11) NOT NULL COMMENT '建立者（管理員ID）',
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `student_id` (`student_id`),
  KEY `created_by` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='補單扣款紀錄';

-- =============================================
-- 檢視表
-- =============================================

DROP TABLE IF EXISTS `student_class_history`;

CREATE ALGORITHM=UNDEFINED SQL SECURITY DEFINER VIEW `student_class_history` AS
SELECT
  `b`.`id` AS `booking_id`,
  `b`.`student_id` AS `student_id`,
  `u_student`.`name` AS `student_name`,
  `u_student`.`nickname` AS `student_nickname`,
  `u_coach`.`name` AS `coach_name`,
  `u_coach`.`nickname` AS `coach_nickname`,
  `u_coach`.`id` AS `coach_id`,
  `s`.`start_time` AS `start_time`,
  `s`.`end_time` AS `end_time`,
  `s`.`duration_hours` AS `duration_hours`,
  `v`.`name` AS `venue_name`,
  `v`.`region` AS `region`,
  `b`.`status` AS `status`,
  `b`.`completed_at` AS `completed_at`,
  `b`.`booked_at` AS `booked_at`
FROM ((((`bookings` `b`
  JOIN `schedules` `s` ON (`b`.`schedule_id` = `s`.`id`))
  JOIN `users` `u_student` ON (`b`.`student_id` = `u_student`.`id`))
  JOIN `users` `u_coach` ON (`s`.`coach_id` = `u_coach`.`id`))
  JOIN `venues` `v` ON (`s`.`venue_id` = `v`.`id`))
WHERE `b`.`booked_at` >= current_timestamp() - INTERVAL 1 YEAR;

-- =============================================
-- 完成
-- =============================================
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
