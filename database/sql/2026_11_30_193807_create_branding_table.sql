-- Production script for Laravel migration 2026_11_30_193807_create_branding_table
-- The application's name, description and logo, set by an administrator on the web Settings page.
-- One row; empty means the standard "Butchery log" name, description and goat logo.
-- Already applied?  SELECT * FROM migrations WHERE migration = '2026_11_30_193807_create_branding_table';

CREATE TABLE IF NOT EXISTS `branding` (
  `id` tinyint unsigned NOT NULL,
  `name` varchar(80) NULL,
  `description` varchar(160) NULL,
  `logo` mediumtext NULL,
  `logo_type` varchar(40) NULL,
  `updated_at` bigint unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) DEFAULT CHARACTER SET utf8mb4 COLLATE 'utf8mb4_unicode_ci';

-- Record it as applied, so `php artisan migrate` will not run it again.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT `m`.`migration`, `m`.`batch` FROM (SELECT '2026_11_30_193807_create_branding_table' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) AS `m`
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_30_193807_create_branding_table');
