-- Production script for Laravel migration 2026_11_30_200050_create_translation_overrides_table
-- Wording an administrator changed on the web Translations page. It replaces the built-in text from
-- lang/<locale>.json on the web page, in server messages and in the Android app.
-- Already applied?  SELECT * FROM migrations WHERE migration = '2026_11_30_200050_create_translation_overrides_table';

CREATE TABLE IF NOT EXISTS `translation_overrides` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `locale` varchar(10) NOT NULL,
  `key_hash` char(64) NOT NULL,
  `key` text NOT NULL,
  `value` text NOT NULL,
  `updated_by` varchar(120) NULL,
  `updated_at` bigint unsigned NOT NULL DEFAULT '0',
  UNIQUE KEY `translation_overrides_locale_key_hash_unique` (`locale`, `key_hash`)
) DEFAULT CHARACTER SET utf8mb4 COLLATE 'utf8mb4_unicode_ci';

-- Record it as applied, so `php artisan migrate` will not run it again.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT `m`.`migration`, `m`.`batch` FROM (SELECT '2026_11_30_200050_create_translation_overrides_table' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) AS `m`
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_30_200050_create_translation_overrides_table');
