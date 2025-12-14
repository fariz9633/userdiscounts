-- ============================================
-- User Discounts Package - Database Schema
-- Laravel 8 Compatible - PHPMyAdmin Version
-- ============================================

-- Step 1: Disable foreign key checks
SET FOREIGN_KEY_CHECKS=0;
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

-- ============================================
-- Table: users (Create if not exists)
-- ============================================
CREATE TABLE IF NOT EXISTS `users` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `remember_token` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- Table: discounts
-- Stores discount definitions
-- ============================================
DROP TABLE IF EXISTS `discounts`;
CREATE TABLE `discounts` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `type` enum('percentage','fixed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'percentage',
  `value` decimal(10,2) NOT NULL,
  `priority` int(11) NOT NULL DEFAULT 0,
  `max_usage_per_user` int(11) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `starts_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `discounts_code_unique` (`code`),
  KEY `discounts_is_active_starts_at_expires_at_index` (`is_active`,`starts_at`,`expires_at`),
  KEY `discounts_priority_index` (`priority`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- Table: user_discounts
-- Pivot table linking users to their assigned discounts
-- ============================================
DROP TABLE IF EXISTS `user_discounts`;
CREATE TABLE `user_discounts` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) UNSIGNED NOT NULL,
  `discount_id` bigint(20) UNSIGNED NOT NULL,
  `usage_count` int(11) NOT NULL DEFAULT 0,
  `assigned_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `revoked_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_discounts_user_id_discount_id_unique` (`user_id`,`discount_id`),
  KEY `user_discounts_discount_id_foreign` (`discount_id`),
  KEY `user_discounts_usage_count_index` (`usage_count`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- Table: discount_audits
-- Audit trail for all discount operations
-- ============================================
DROP TABLE IF EXISTS `discount_audits`;
CREATE TABLE `discount_audits` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) UNSIGNED NOT NULL,
  `discount_id` bigint(20) UNSIGNED NOT NULL,
  `action` enum('assigned','revoked','applied') COLLATE utf8mb4_unicode_ci NOT NULL,
  `original_amount` decimal(10,2) DEFAULT NULL,
  `discount_amount` decimal(10,2) DEFAULT NULL,
  `final_amount` decimal(10,2) DEFAULT NULL,
  `metadata` json DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `discount_audits_user_id_foreign` (`user_id`),
  KEY `discount_audits_discount_id_foreign` (`discount_id`),
  KEY `discount_audits_user_id_discount_id_index` (`user_id`,`discount_id`),
  KEY `discount_audits_action_index` (`action`),
  KEY `discount_audits_created_at_index` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- Add Foreign Key Constraints
-- ============================================
ALTER TABLE `user_discounts`
  ADD CONSTRAINT `user_discounts_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `user_discounts_discount_id_foreign` FOREIGN KEY (`discount_id`) REFERENCES `discounts` (`id`) ON DELETE CASCADE;

ALTER TABLE `discount_audits`
  ADD CONSTRAINT `discount_audits_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `discount_audits_discount_id_foreign` FOREIGN KEY (`discount_id`) REFERENCES `discounts` (`id`) ON DELETE CASCADE;

-- ============================================
-- Sample Data (Optional)
-- ============================================

-- Sample discounts
INSERT INTO `discounts` (`code`, `name`, `description`, `type`, `value`, `priority`, `max_usage_per_user`, `is_active`, `starts_at`, `expires_at`, `created_at`, `updated_at`) VALUES
('WELCOME10', 'Welcome Discount', '10% off for new users', 'percentage', 10.00, 5, NULL, 1, NULL, NULL, NOW(), NOW()),
('SAVE20', 'Save 20%', '20% off on all purchases', 'percentage', 20.00, 10, 5, 1, NULL, NULL, NOW(), NOW()),
('FIXED15', 'Fixed $15 Off', 'Get $15 off your order', 'fixed', 15.00, 3, 3, 1, NULL, NULL, NOW(), NOW()),
('SUMMER25', 'Summer Sale', '25% off summer collection', 'percentage', 25.00, 8, NULL, 1, '2024-06-01 00:00:00', '2024-08-31 23:59:59', NOW(), NOW()),
('VIP30', 'VIP Discount', '30% off for VIP members', 'percentage', 30.00, 15, NULL, 1, NULL, NULL, NOW(), NOW());

-- Sample user (optional - for testing)
INSERT INTO `users` (`name`, `email`, `password`, `created_at`, `updated_at`) VALUES
('Test User', 'test@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', NOW(), NOW());

-- ============================================
-- Commit and Re-enable Foreign Key Checks
-- ============================================
COMMIT;
SET FOREIGN_KEY_CHECKS=1;

-- ============================================
-- Notes:
-- ============================================
-- 1. This schema creates the 'users' table if it doesn't exist
-- 2. Foreign key checks are temporarily disabled during table creation
-- 3. Tables are dropped and recreated to avoid conflicts
-- 4. Foreign keys are added AFTER all tables are created
-- 5. Sample data includes 5 discounts and 1 test user
-- 6. Test user password is 'password' (bcrypt hashed)

