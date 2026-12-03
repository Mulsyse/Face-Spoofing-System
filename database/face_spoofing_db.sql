-- ============================================================================
--  Face Recognition Authentication System – Face Spoofing Vulnerability Analysis
--  Database : face_spoofing_db
--  Engine   : MySQL 8 / MariaDB 10.4+ (XAMPP)  |  Charset: utf8mb4
--  Cara impor: phpMyAdmin → tab "Import" → pilih file ini → Go
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `face_spoofing_db`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `face_spoofing_db`;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `security_tests`;
DROP TABLE IF EXISTS `login_logs`;
DROP TABLE IF EXISTS `users`;
SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------------------------
-- Tabel users
--   face_data       : template wajah (embedding) TERENKRIPSI AES-256-GCM oleh PHP.
--                     Isinya bukan gambar, tetapi tetap data biometrik → jangan
--                     pernah ditampilkan atau diekspor lewat API.
--   face_image_path : nama file gambar wajah di folder uploads/faces (dilindungi
--                     .htaccess; hanya bisa dibuka lewat api/face_image.php oleh
--                     pemiliknya sendiri).
-- ----------------------------------------------------------------------------
CREATE TABLE `users` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`            VARCHAR(100) NOT NULL,
  `username`        VARCHAR(50)  NOT NULL,
  `password`        VARCHAR(255) NOT NULL COMMENT 'hasil password_hash()',
  `face_data`       MEDIUMTEXT   NOT NULL COMMENT 'embedding wajah terenkripsi (AES-256-GCM, base64)',
  `face_image_path` VARCHAR(255) NOT NULL,
  `created_at`      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Tabel login_logs
--   Mencatat SETIAP percobaan autentikasi (login normal maupun pengujian
--   serangan). user_id boleh NULL agar percobaan dengan username yang tidak
--   ada tetap tercatat (attempted_username).
--   attempt_type: normal_login | test_genuine_live | test_print_photo |
--                 test_phone_screen | test_monitor_screen | test_video_replay |
--                 test_other_person
-- ----------------------------------------------------------------------------
CREATE TABLE `login_logs` (
  `id`                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`             INT UNSIGNED NULL,
  `attempted_username`  VARCHAR(50)  NOT NULL,
  `login_time`          DATETIME     NOT NULL,
  `logout_time`         DATETIME     NULL,
  `login_status`        VARCHAR(30)  NOT NULL COMMENT 'Berhasil | Gagal',
  `recognition_version` VARCHAR(30)  NOT NULL COMMENT 'Version 1 | Version 2',
  `attempt_type`        VARCHAR(40)  NOT NULL DEFAULT 'normal_login',
  `spoofing_detected`   TINYINT(1)   NOT NULL DEFAULT 0,
  `detection_result`    TEXT         NULL COMMENT 'ringkasan JSON hasil pemeriksaan (tanpa data biometrik)',
  `ip_address`          VARCHAR(45)  NULL,
  PRIMARY KEY (`id`),
  KEY `idx_logs_user` (`user_id`, `login_time`),
  KEY `idx_logs_rate` (`attempted_username`, `login_time`),
  KEY `idx_logs_ip` (`ip_address`, `login_time`),
  CONSTRAINT `fk_logs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Tabel security_tests
--   Hasil halaman "Security Testing". Hanya percobaan yang VALID (wajah
--   terbaca) yang disimpan, supaya statistik tidak tercemar kegagalan teknis.
--   scenario: genuine_live | print_photo | phone_screen | monitor_screen |
--             video_replay | other_person
--   Metrik Face Recognition memakai kolom recognition_match / face_distance.
--   Metrik PAD memakai kolom authenticated / spoofing_detected.
-- ----------------------------------------------------------------------------
CREATE TABLE `security_tests` (
  `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`           INT UNSIGNED NOT NULL COMMENT 'akun yang menjadi target pengujian',
  `login_log_id`      INT UNSIGNED NULL,
  `version`           VARCHAR(30)  NOT NULL,
  `scenario`          VARCHAR(30)  NOT NULL,
  `expected_outcome`  VARCHAR(120) NOT NULL,
  `authenticated`     TINYINT(1)   NOT NULL,
  `spoofing_detected` TINYINT(1)   NOT NULL DEFAULT 0,
  `liveness_passed`   TINYINT(1)   NULL COMMENT 'NULL = liveness tidak diperiksa (Version 1)',
  `recognition_match` TINYINT(1)   NULL COMMENT 'NULL = pencocokan tidak dijalankan',
  `face_distance`     DECIMAL(8,6) NULL COMMENT 'jarak cosine; makin kecil makin mirip',
  `verdict`           VARCHAR(80)  NOT NULL,
  `detection_result`  TEXT         NULL,
  `created_at`        DATETIME     NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_tests_version_scenario` (`version`, `scenario`),
  KEY `idx_tests_user` (`user_id`, `created_at`),
  CONSTRAINT `fk_tests_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_tests_log` FOREIGN KEY (`login_log_id`) REFERENCES `login_logs` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
