-- ==============================================================================
-- WebLingo PHP app: MySQL / MariaDB schema
-- Import this file in phpMyAdmin (cPanel), or just open the tool: missing
-- tables and columns are created automatically on first visit.
-- ==============================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';
SET foreign_key_checks = 0;
SET sql_mode = 'NO_AUTO_VALUE_ON_ZERO';

CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(255) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(255) NOT NULL,
  `role` VARCHAR(50) NOT NULL DEFAULT 'owner',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `projects` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(255) NOT NULL,
  `base_url` TEXT NOT NULL,
  `source_language` VARCHAR(10) NOT NULL DEFAULT 'en',
  `target_languages` JSON NOT NULL,
  `is_auto_publish` TINYINT(1) NOT NULL DEFAULT 0,
  `api_key` VARCHAR(64) NOT NULL,
  `widget_settings` JSON NULL DEFAULT NULL,
  `detected` JSON NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `projects_api_key_unique` (`api_key`),
  KEY `projects_user_id_idx` (`user_id`),
  CONSTRAINT `fk_projects_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `project_domains` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `project_id` INT UNSIGNED NOT NULL,
  `domain` VARCHAR(255) NOT NULL,
  `is_verified` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `project_domains_unique` (`project_id`, `domain`),
  CONSTRAINT `fk_project_domains_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `supported_languages` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(10) NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `native_name` VARCHAR(100) NOT NULL,
  `is_rtl` TINYINT(1) NOT NULL DEFAULT 0,
  `is_installed` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `languages_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `pages` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `project_id` INT UNSIGNED NOT NULL,
  `url_path` VARCHAR(500) NOT NULL,
  `title` VARCHAR(255) NOT NULL DEFAULT 'Untitled Page',
  `extraction_status` VARCHAR(50) NOT NULL DEFAULT 'pending',
  `translation_status` VARCHAR(50) NOT NULL DEFAULT 'untranslated',
  `string_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `last_extracted_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `pages_project_id_idx` (`project_id`),
  UNIQUE KEY `pages_project_url_unique` (`project_id`, `url_path`(191)),
  CONSTRAINT `fk_pages_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `source_strings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `project_id` INT UNSIGNED NOT NULL,
  `content_hash` VARCHAR(64) NOT NULL,
  `source_text` MEDIUMTEXT NOT NULL,
  `word_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `context_hint` VARCHAR(100) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `source_strings_project_id_idx` (`project_id`),
  UNIQUE KEY `source_strings_hash_unique` (`project_id`, `content_hash`),
  CONSTRAINT `fk_source_strings_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `page_strings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `page_id` INT UNSIGNED NOT NULL,
  `string_id` INT UNSIGNED NOT NULL,
  `dom_selector` VARCHAR(255) NULL DEFAULT NULL,
  `occurrence_index` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `page_strings_page_id_idx` (`page_id`),
  KEY `page_strings_string_id_idx` (`string_id`),
  CONSTRAINT `fk_page_strings_page` FOREIGN KEY (`page_id`) REFERENCES `pages` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_page_strings_string` FOREIGN KEY (`string_id`) REFERENCES `source_strings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `translations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `string_id` INT UNSIGNED NOT NULL,
  `target_language` VARCHAR(10) NOT NULL,
  `translated_text` MEDIUMTEXT NOT NULL,
  `status` VARCHAR(50) NOT NULL DEFAULT 'draft',
  `model_version` VARCHAR(50) NOT NULL DEFAULT 'ct2-int8-1.0',
  `is_reviewed` TINYINT(1) NOT NULL DEFAULT 0,
  `reviewed_by` INT UNSIGNED NULL DEFAULT NULL,
  `reviewed_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `translations_string_id_idx` (`string_id`),
  UNIQUE KEY `translations_unique_pair` (`string_id`, `target_language`),
  CONSTRAINT `fk_translations_string` FOREIGN KEY (`string_id`) REFERENCES `source_strings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_translations_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `translation_jobs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `project_id` INT UNSIGNED NOT NULL,
  `page_id` INT UNSIGNED NULL DEFAULT NULL,
  `target_language` VARCHAR(10) NOT NULL,
  `status` VARCHAR(50) NOT NULL DEFAULT 'pending',
  `total_strings` INT UNSIGNED NOT NULL DEFAULT 0,
  `completed_strings` INT UNSIGNED NOT NULL DEFAULT 0,
  `error_message` TEXT NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `translation_jobs_project_id_idx` (`project_id`),
  CONSTRAINT `fk_translation_jobs_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `glossary_entries` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `project_id` INT UNSIGNED NOT NULL,
  `source_term` VARCHAR(255) NOT NULL,
  `target_term` VARCHAR(255) NOT NULL,
  `target_language` VARCHAR(10) NOT NULL,
  `notes` TEXT NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `glossary_project_id_idx` (`project_id`),
  UNIQUE KEY `glossary_term_pair` (`project_id`, `source_term`, `target_language`),
  CONSTRAINT `fk_glossary_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `installation_tokens` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `project_id` INT UNSIGNED NOT NULL,
  `token` VARCHAR(64) NOT NULL,
  `domain_whitelist` JSON NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `expires_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tokens_token_unique` (`token`),
  CONSTRAINT `fk_installation_tokens_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audit_events` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NULL DEFAULT NULL,
  `project_id` INT UNSIGNED NULL DEFAULT NULL,
  `event_type` VARCHAR(100) NOT NULL,
  `details` JSON NOT NULL,
  `ip_address` VARCHAR(45) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `audit_events_project_id_idx` (`project_id`),
  CONSTRAINT `fk_audit_events_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_audit_events_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `usage_statistics` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `project_id` INT UNSIGNED NOT NULL,
  `date` VARCHAR(10) NOT NULL,
  `page_views` INT UNSIGNED NOT NULL DEFAULT 0,
  `translated_chars` INT UNSIGNED NOT NULL DEFAULT 0,
  `widget_requests` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `usage_project_date_unique` (`project_id`, `date`),
  CONSTRAINT `fk_usage_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Translation memory: required by TranslationEngine.php. These tables are
-- missing from the original migrations/mysql_schema.sql.
CREATE TABLE IF NOT EXISTS `user_translation_memory` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `source_hash` VARCHAR(64) NOT NULL,
  `source_lang` VARCHAR(10) NOT NULL,
  `target_lang` VARCHAR(10) NOT NULL,
  `source_text` TEXT NOT NULL,
  `translated_text` TEXT NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `utm_user_id_idx` (`user_id`),
  UNIQUE KEY `utm_unique` (`user_id`, `source_hash`, `source_lang`, `target_lang`),
  CONSTRAINT `fk_utm_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `shared_translation_memory` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `source_hash` VARCHAR(64) NOT NULL,
  `source_lang` VARCHAR(10) NOT NULL,
  `target_lang` VARCHAR(10) NOT NULL,
  `source_text` TEXT NOT NULL,
  `translated_text` TEXT NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `stm_unique` (`source_hash`, `source_lang`, `target_lang`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every script generated for a website (header loader, console test,
-- standalone file) is recorded here, so each site keeps its own history.
CREATE TABLE IF NOT EXISTS `script_builds` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `project_id` INT UNSIGNED NOT NULL,
  `kind` VARCHAR(20) NOT NULL,
  `version` VARCHAR(64) NOT NULL,
  `languages` JSON NOT NULL,
  `size_bytes` INT UNSIGNED NOT NULL DEFAULT 0,
  `content` MEDIUMTEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `script_builds_project_idx` (`project_id`, `kind`),
  CONSTRAINT `fk_script_builds_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Images found on the website. Text read from them (OCR, done in the staff
-- browser) is stored as `ocr_lines` with positions; each line is also a normal
-- source string, so it is translated like any other text.
CREATE TABLE IF NOT EXISTS `site_images` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `project_id` INT UNSIGNED NOT NULL,
  `url` VARCHAR(1000) NOT NULL,
  `url_hash` CHAR(64) NOT NULL,
  `page_url` VARCHAR(1000) NULL DEFAULT NULL,
  `alt` VARCHAR(255) NULL DEFAULT NULL,
  `is_logo` TINYINT(1) NOT NULL DEFAULT 0,
  `enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `status` VARCHAR(20) NOT NULL DEFAULT 'new',
  `natural_width` INT UNSIGNED NOT NULL DEFAULT 0,
  `natural_height` INT UNSIGNED NOT NULL DEFAULT 0,
  `ocr_lines` JSON NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `site_images_unique` (`project_id`, `url_hash`),
  CONSTRAINT `fk_site_images_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A translated version of an image, uploaded by staff, per language.
CREATE TABLE IF NOT EXISTS `image_overrides` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `image_id` INT UNSIGNED NOT NULL,
  `target_language` VARCHAR(10) NOT NULL,
  `file` VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `image_overrides_unique` (`image_id`, `target_language`),
  CONSTRAINT `fk_image_overrides_image` FOREIGN KEY (`image_id`) REFERENCES `site_images` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET foreign_key_checks = 1;
