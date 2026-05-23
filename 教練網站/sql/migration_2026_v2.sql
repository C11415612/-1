-- ============================================================
-- Migration: 2026 v2 新功能
-- 用途：補單金額拆分、補單簽到流程、教練邀請特定學員
-- ============================================================
-- 執行前請備份資料庫！
-- mysqldump -u USER -p DATABASE > backup_before_v2.sql
-- ============================================================

-- ----------------------------------------------------------
-- 1. bookings 表新增欄位：補單金額拆分 + 簽到過期時間
-- ----------------------------------------------------------
ALTER TABLE `bookings`
    ADD COLUMN IF NOT EXISTS `coach_fee` DECIMAL(10,2) DEFAULT 0.00 COMMENT '教練費（拆分）' AFTER `credits_deducted`,
    ADD COLUMN IF NOT EXISTS `venue_fee` DECIMAL(10,2) DEFAULT 0.00 COMMENT '場地費（拆分）' AFTER `coach_fee`,
    ADD COLUMN IF NOT EXISTS `light_fee` DECIMAL(10,2) DEFAULT 0.00 COMMENT '燈光費（拆分）' AFTER `venue_fee`,
    ADD COLUMN IF NOT EXISTS `peak_surcharge` DECIMAL(10,2) DEFAULT 0.00 COMMENT '尖峰使用費' AFTER `light_fee`,
    ADD COLUMN IF NOT EXISTS `signin_expires_at` DATETIME DEFAULT NULL COMMENT '簽到期限（過期自動完成）' AFTER `check_out_time`,
    ADD COLUMN IF NOT EXISTS `invited_student_id` INT(11) DEFAULT NULL COMMENT '教練邀請的指定學員（僅此學員可同意）' AFTER `student_id`,
    ADD COLUMN IF NOT EXISTS `invitation_status` ENUM('pending','accepted','declined') DEFAULT NULL COMMENT '邀請狀態' AFTER `invited_student_id`;

-- bookings 狀態 enum 新增 pending_signin（補單等待簽到）
ALTER TABLE `bookings`
    MODIFY COLUMN `status` ENUM('pending','reserved','confirmed','in_progress','completed','cancelled','rejected','noshow','pending_signin','invited') 
    NOT NULL DEFAULT 'pending';

-- ----------------------------------------------------------
-- 2. schedules 表新增欄位：教練邀請特定學員
-- ----------------------------------------------------------
ALTER TABLE `schedules`
    ADD COLUMN IF NOT EXISTS `invited_student_id` INT(11) DEFAULT NULL COMMENT '教練指定學員ID（僅此學員可預約）' AFTER `venue_id`,
    ADD COLUMN IF NOT EXISTS `is_recurring_parent` TINYINT(1) DEFAULT 0 COMMENT '是否為重複排程的來源' AFTER `notes`,
    ADD COLUMN IF NOT EXISTS `recurring_group_id` VARCHAR(32) DEFAULT NULL COMMENT '重複排程群組ID' AFTER `is_recurring_parent`,
    ADD INDEX IF NOT EXISTS `idx_invited_student` (`invited_student_id`),
    ADD INDEX IF NOT EXISTS `idx_recurring_group` (`recurring_group_id`);

-- schedules 狀態 enum 新增 invited（教練邀請中）
ALTER TABLE `schedules`
    MODIFY COLUMN `status` ENUM('open','booked','completed','cancelled','invited') NOT NULL DEFAULT 'open';

-- ----------------------------------------------------------
-- 3. 初始化既有資料：推算 coach_fee / venue_fee
-- ----------------------------------------------------------
-- 為既有的 bookings 回填教練費＝時薪×時數（避免 NULL）
UPDATE `bookings` b
JOIN `schedules` s ON b.schedule_id = s.id
LEFT JOIN `coach_profiles` cp ON s.coach_id = cp.user_id
SET b.coach_fee = COALESCE(cp.base_hourly_rate, 1500) * s.duration_hours,
    b.venue_fee = COALESCE(s.venue_fee, 0),
    b.light_fee = COALESCE(s.light_fee, 0)
WHERE (b.coach_fee IS NULL OR b.coach_fee = 0)
  AND b.credits_deducted IS NOT NULL;
