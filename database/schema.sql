-- ============================================================================
-- Brighton Decor — Production MySQL Database Schema
-- Compatible with MySQL 8.0+ and MariaDB 10.4+ (Hostinger Premium Shared Hosting)
-- Engine: InnoDB | Charset: utf8mb4
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- ----------------------------------------------------------------------------
-- 1. Appointments & Free Site Measurement Bookings
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `appointments` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reference_code` VARCHAR(16) NOT NULL,
  `lead_type` ENUM('measurement', '3d_studio', 'consultation') NOT NULL DEFAULT 'measurement',
  `customer_name` VARCHAR(100) NOT NULL,
  `customer_email` VARCHAR(191) NOT NULL,
  `customer_phone` VARCHAR(30) NOT NULL,
  `service_type` VARCHAR(120) NOT NULL,
  `preferred_date` DATE NOT NULL,
  `preferred_time` VARCHAR(60) NOT NULL,
  `property_address` VARCHAR(255) NULL DEFAULT NULL,
  `notes` TEXT NULL,
  `room_look_json` JSON NULL,
  `has_screenshot` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `status` ENUM('pending_confirmation', 'confirmed', 'completed', 'cancelled') NOT NULL DEFAULT 'pending_confirmation',
  `submission_hash` CHAR(64) NOT NULL,
  `admin_email_sent` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `customer_email_sent` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `client_ip` VARCHAR(45) NULL DEFAULT NULL,
  `user_agent` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_appointments_reference` (`reference_code`),
  KEY `idx_appointments_email` (`customer_email`),
  KEY `idx_appointments_date_status` (`preferred_date`, `status`),
  KEY `idx_appointments_hash_created` (`submission_hash`, `created_at`),
  KEY `idx_appointments_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Contact Messages, Product Quotes & Custom Design Enquiries
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `contact_messages` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reference_code` VARCHAR(16) NOT NULL,
  `inquiry_type` ENUM('general', 'quote', 'team', '3d_studio') NOT NULL DEFAULT 'general',
  `customer_name` VARCHAR(100) NOT NULL,
  `customer_email` VARCHAR(191) NOT NULL,
  `customer_phone` VARCHAR(30) NULL DEFAULT NULL,
  `subject` VARCHAR(180) NOT NULL,
  `service_interest` VARCHAR(120) NULL DEFAULT NULL,
  `product_id` VARCHAR(80) NULL DEFAULT NULL,
  `product_name` VARCHAR(120) NULL DEFAULT NULL,
  `message` TEXT NOT NULL,
  `room_look_json` JSON NULL,
  `has_screenshot` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `status` ENUM('new', 'in_progress', 'replied', 'archived') NOT NULL DEFAULT 'new',
  `submission_hash` CHAR(64) NOT NULL,
  `admin_email_sent` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `customer_email_sent` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `client_ip` VARCHAR(45) NULL DEFAULT NULL,
  `user_agent` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_contact_reference` (`reference_code`),
  KEY `idx_contact_email` (`customer_email`),
  KEY `idx_contact_type_status` (`inquiry_type`, `status`),
  KEY `idx_contact_hash_created` (`submission_hash`, `created_at`),
  KEY `idx_contact_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Persistent API Rate Limiting (Shared Hosting Friendly)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `api_rate_limits` (
  `rate_key` VARCHAR(80) NOT NULL,
  `attempts` INT UNSIGNED NOT NULL DEFAULT 1,
  `window_start` INT UNSIGNED NOT NULL,
  `expires_at` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`rate_key`),
  KEY `idx_rate_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
