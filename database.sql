-- =====================================================
-- ระบบจองกิจกรรม Sriyapai Activities
-- โรงเรียนศรียาภัย
-- Database: sql_activities_sriyapai_ac_th
-- =====================================================

SET NAMES utf8mb4;
SET CHARACTER SET utf8mb4;

-- =====================================================
-- ตาราง: admins — ผู้ดูแลระบบ
-- =====================================================
CREATE TABLE IF NOT EXISTS `admins` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- รหัสผ่าน admin = 'admin' (bcrypt hash)
INSERT INTO `admins` (`username`, `password_hash`) VALUES
('admin', '$2y$10$8K1p/a0dL1LXMIgoEDFrwOfy/cQhOYOy1GkQbqylF8lcjMnqRuKXi');

-- =====================================================
-- ตาราง: system_config — ค่าตั้งค่าระบบ (key-value)
-- =====================================================
CREATE TABLE IF NOT EXISTS `system_config` (
    `config_key` VARCHAR(50) NOT NULL PRIMARY KEY,
    `config_value` VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `system_config` (`config_key`, `config_value`) VALUES
('m3_tables', '53'),
('m6_tables', '52'),
('teacher_m3_tables', '5'),
('teacher_m6_tables', '5'),
('is_open', '1'),
('active_term_id', '1'),
('system_name', 'ระบบเลือกกิจกรรมชุมนุม'),
('school_name', 'โรงเรียนศรียาภัย'),
('site_logo', 'SP_LOGO-1536x1536-1.png'),
('site_favicon', 'SP_LOGO-1536x1536-1.png'),
('theme_primary_color', '#ff8a00'),
('theme_secondary_color', '#ff5f6d'),
('theme_button_color', '#1d4ed8'),
('theme_badge_color', '#16a34a'),
('theme_progress_color', '#ff7605');

-- =====================================================
-- Table: academic_terms
-- =====================================================
CREATE TABLE IF NOT EXISTS `academic_terms` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `term_no` TINYINT UNSIGNED NOT NULL,
    `academic_year` SMALLINT UNSIGNED NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uniq_term_year` (`term_no`, `academic_year`),
    INDEX `idx_is_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `academic_terms` (`id`, `term_no`, `academic_year`, `is_active`) VALUES
(1, 1, 2568, 1),
(2, 2, 2568, 0)
ON DUPLICATE KEY UPDATE
`term_no` = VALUES(`term_no`),
`academic_year` = VALUES(`academic_year`);

-- =====================================================
-- ตาราง: students — ข้อมูลนักเรียน
-- =====================================================
CREATE TABLE IF NOT EXISTS `students` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `student_id` VARCHAR(10) NOT NULL UNIQUE COMMENT 'เลขประจำตัวนักเรียน',
    `citizen_id` VARCHAR(13) NOT NULL COMMENT 'เลขประจำตัวประชาชน',
    `prefix` VARCHAR(20) NOT NULL COMMENT 'คำนำหน้า',
    `gender` ENUM('male','female') NOT NULL DEFAULT 'male' COMMENT 'เพศ',
    `status` ENUM('active','moved_in','moved_out','resigned','graduated') NOT NULL DEFAULT 'active' COMMENT 'สถานะนักเรียน',
    `entry_date` DATE NULL DEFAULT NULL COMMENT 'วันที่เริ่มนับเลขที่',
    `name` VARCHAR(100) NOT NULL COMMENT 'ชื่อ-สกุล',
    `level` ENUM('ม.1','ม.2','ม.3','ม.4','ม.5','ม.6') NOT NULL COMMENT 'ระดับชั้น',
    `room` TINYINT UNSIGNED NOT NULL COMMENT 'ห้อง',
    `number` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'เลขที่',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_level` (`level`),
    INDEX `idx_room` (`level`, `room`),
    INDEX `idx_status` (`status`),
    INDEX `idx_gender` (`gender`),
    INDEX `idx_entry_date` (`entry_date`),
    INDEX `idx_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- ตาราง: bookings — การจองโต๊ะของนักเรียน
-- =====================================================
CREATE TABLE IF NOT EXISTS `bookings` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `student_id` VARCHAR(10) NOT NULL UNIQUE COMMENT 'FK -> students.student_id',
    `table_id` INT UNSIGNED NOT NULL COMMENT 'หมายเลขโต๊ะภายในระบบ',
    `booked_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_table` (`table_id`),
    CONSTRAINT `fk_booking_student` FOREIGN KEY (`student_id`)
        REFERENCES `students`(`student_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- ตาราง: teachers — ครูที่ถูกเพิ่มเข้าโต๊ะ (โดย admin)
-- =====================================================
CREATE TABLE IF NOT EXISTS `teachers` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `tc_id` VARCHAR(20) NOT NULL UNIQUE COMMENT 'รหัสประจำตัวครู (ใช้เป็น username)',
    `tc_citizen_id` VARCHAR(13) NOT NULL COMMENT 'เลขประจำตัวประชาชนครู (ใช้เป็น password)',
    `name` VARCHAR(100) NOT NULL COMMENT 'ชื่อครู',
    `username` VARCHAR(50) NULL UNIQUE,
    `password_hash` VARCHAR(255) NULL,
    `club_id` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'รหัสชุมนุม (0 = ยังไม่ระบุ)',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_club` (`club_id`),
    INDEX `idx_tc_id` (`tc_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- ตาราง: csrf_tokens — CSRF protection tokens
-- =====================================================
CREATE TABLE IF NOT EXISTS `csrf_tokens` (
    `token` VARCHAR(64) NOT NULL PRIMARY KEY,
    `session_id` VARCHAR(128) NOT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_session` (`session_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- ตาราง: table_locks — การล็อคโต๊ะขณะจอง
-- =====================================================
CREATE TABLE IF NOT EXISTS `table_locks` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `table_id` INT UNSIGNED NOT NULL,
    `student_id` VARCHAR(10) NOT NULL,
    `student_name` VARCHAR(100) NOT NULL,
    `locked_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_table` (`table_id`),
    INDEX `idx_student` (`student_id`),
    INDEX `idx_time` (`locked_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- ตาราง: club_attendance — การเช็คชื่อ
-- =====================================================
CREATE TABLE IF NOT EXISTS `club_attendance` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `club_id` INT UNSIGNED NOT NULL,
    `student_id` VARCHAR(10) NOT NULL,
    `week_no` TINYINT UNSIGNED NOT NULL,
    `attendance_date` DATE NULL,
    `status` ENUM('present', 'absent', 'leave', 'late') NOT NULL DEFAULT 'present',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_club_week` (`club_id`, `week_no`),
    INDEX `idx_club_date` (`club_id`, `attendance_date`),
    INDEX `idx_club_student_date` (`club_id`, `student_id`, `attendance_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- ตาราง: club_reports — รายงานผลกิจกรรม (รูปภาพ)
-- =====================================================
CREATE TABLE IF NOT EXISTS `club_reports` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `club_id` INT UNSIGNED NOT NULL,
    `week_no` TINYINT UNSIGNED NOT NULL,
    `activity_date` DATE NULL,
    `image1_path` VARCHAR(255) NULL,
    `image2_path` VARCHAR(255) NULL,
    `notes` TEXT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_report_week` (`club_id`, `week_no`),
    INDEX `idx_report_date` (`club_id`, `activity_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- Mock Data: ...

-- สร้าง Stored Procedure สำหรับ generate ข้อมูลนักเรียน
DROP PROCEDURE IF EXISTS `generate_mock_students`;
DELIMITER //
CREATE PROCEDURE `generate_mock_students`()
BEGIN
    DECLARE i INT DEFAULT 1;

    -- ม.3 (526 คน)
    WHILE i <= 526 DO
        INSERT INTO `students` (`student_id`, `citizen_id`, `prefix`, `name`, `level`, `room`, `number`)
        VALUES (
            CAST(30000 + i AS CHAR),
            CONCAT('13', LPAD(CAST(30000 + i AS CHAR), 11, '0')),
            IF(i % 2 = 0, 'ด.ญ.', 'ด.ช.'),
            CONCAT('นักเรียน ม.3 คนที่ ', i),
            'ม.3',
            CEIL(i / 40),
            (i % 40) + 1
        );
        SET i = i + 1;
    END WHILE;

    -- ม.6 (511 คน)
    SET i = 1;
    WHILE i <= 511 DO
        INSERT INTO `students` (`student_id`, `citizen_id`, `prefix`, `name`, `level`, `room`, `number`)
        VALUES (
            CAST(60000 + i AS CHAR),
            CONCAT('16', LPAD(CAST(60000 + i AS CHAR), 11, '0')),
            IF(i % 2 = 0, 'นางสาว', 'นาย'),
            CONCAT('นักเรียน ม.6 คนที่ ', i),
            'ม.6',
            CEIL(i / 40),
            (i % 40) + 1
        );
        SET i = i + 1;
    END WHILE;

    -- อัปเดตข้อมูล Demo users
    UPDATE `students` SET `name` = 'สมชาย ใจดี', `citizen_id` = '1300000000001'
        WHERE `student_id` = '30001';
    UPDATE `students` SET `name` = 'กรกนก งดงาม', `citizen_id` = '1600000000001'
        WHERE `student_id` = '60001';
END //
DELIMITER ;

-- เรียก Procedure แล้วลบทิ้ง
CALL `generate_mock_students`();
DROP PROCEDURE IF EXISTS `generate_mock_students`;
